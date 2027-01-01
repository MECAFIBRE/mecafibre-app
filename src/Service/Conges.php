<?php

namespace App\Service;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\Reglage;
use App\Form\ReglesConges;
use App\Repository\DemandeCongeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Demandes d'absence et soldes de congés payés. */
class Conges
{
    private const REGLAGE = 'conges.';
    /** 30 jours ouvrables valent 25 jours ouvrés. */
    private const OUVRES_PAR_OUVRABLE = 5 / 6;

    private ?ReglesConges $regles = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DemandeCongeRepository $demandes,
        private readonly JoursOuvres $joursOuvres,
        private readonly ValidationsSemaine $validations,
        private readonly ClockInterface $clock,
    ) {
    }

    public function regles(): ReglesConges
    {
        if (null === $this->regles) {
            $this->regles = new ReglesConges();

            foreach (get_object_vars($this->regles) as $champ => $defaut) {
                $valeur = $this->em->find(Reglage::class, self::REGLAGE.$champ)?->getValeur() ?? $defaut;
                settype($valeur, \gettype($defaut));
                $this->regles->$champ = $valeur;
            }
        }

        return $this->regles;
    }

    public function regler(ReglesConges $regles): void
    {
        foreach (get_object_vars($regles) as $champ => $valeur) {
            $reglage = $this->em->find(Reglage::class, self::REGLAGE.$champ) ?? new Reglage(self::REGLAGE.$champ, '');
            $this->em->persist($reglage->setValeur((string) $valeur));
        }

        $this->em->flush();
        $this->regles = null;
    }

    /**
     * Jours décomptés pour une absence. En jours ouvrables, on compte du premier jour qui aurait été
     * travaillé jusqu'à la veille de la reprise : une semaine du lundi au vendredi vaut donc 6 jours.
     */
    public function jours(string $type, \DateTimeImmutable $debut, \DateTimeImmutable $fin): int
    {
        if (\in_array($type, [DemandeConge::MALADIE, DemandeConge::ACCIDENT_TRAVAIL], true)) {
            return (int) $debut->diff($fin)->days + 1;
        }

        $ouvrables = DemandeConge::CONGES_PAYES === $type && !$this->regles()->enOuvres();
        $jour = $this->joursOuvres->prochain($debut);

        if ($jour > $fin) {
            return 0;
        }

        $reprise = $ouvrables ? $this->joursOuvres->prochain($fin->modify('+1 day')) : $fin->modify('+1 day');

        for ($nombre = 0; $jour < $reprise; $jour = $jour->modify('+1 day')) {
            $compte = $ouvrables
                ? 7 !== (int) $jour->format('N') && !$this->joursOuvres->estFerie($jour)
                : $this->joursOuvres->estOuvre($jour);
            $nombre += (int) $compte;
        }

        return $nombre;
    }

    public function joursDe(DemandeConge $demande): int
    {
        return $this->jours($demande->getType(), $demande->getDebut(), $demande->getFin());
    }

    /** « 6 jours ouvrables », selon ce qui est compté pour ce type d'absence. */
    public function decompte(DemandeConge $demande): string
    {
        $jours = $this->joursDe($demande);
        $unite = match (true) {
            \in_array($demande->getType(), [DemandeConge::MALADIE, DemandeConge::ACCIDENT_TRAVAIL], true) => ['calendaire', 'calendaires'],
            DemandeConge::CONGES_PAYES === $demande->getType() && !$this->regles()->enOuvres() => ['ouvrable', 'ouvrables'],
            default => ['ouvré', 'ouvrés'],
        };

        return \sprintf('%d %s %s', $jours, $jours > 1 ? 'jours' : 'jour', $unite[$jours > 1 ? 1 : 0]);
    }

    /**
     * Solde de congés payés à une date, ou null tant qu'un responsable n'a pas saisi le solde de départ.
     *
     * « precedents » vient des périodes terminées, « en_cours » de la période en cours. Les jours non pris
     * en fin de période sont signalés, jamais retirés : ce choix revient au responsable.
     *
     * @return array{restant: float, precedents: float, en_cours: float, pris: float, en_attente: int, a_prendre: float, avant_le: \DateTimeImmutable, rappel: bool}|null
     */
    public function solde(Intervenant $intervenant, ?\DateTimeImmutable $au = null): ?array
    {
        if (null === $depuis = $intervenant->getCongesDepuis()) {
            return null;
        }

        $au = max(($au ?? $this->clock->now())->setTime(0, 0), $depuis);
        $demandes = $this->demandes->enCoursPour($intervenant);
        $precedents = $intervenant->getCongesPrecedents();
        $enCours = 0.0;

        for ($periode = $this->debutPeriode($depuis); $periode <= $au; $periode = $suivante) {
            $suivante = $periode->modify('+1 year');
            $acquis = $this->acquis($demandes, max($periode, $depuis), min($suivante, $au), $periode <= $depuis ? $intervenant->getCongesEnCours() : 0.0);

            if ($suivante <= $au) {
                // Une période terminée s'arrondit au jour entier supérieur
                $precedents += ceil($acquis);
            } else {
                $enCours = $acquis;
            }
        }

        $pris = $intervenant->getCongesDejaPris();
        $enAttente = 0;

        foreach ($demandes as $demande) {
            if (DemandeConge::CONGES_PAYES !== $demande->getType() || $demande->getFin() < $depuis) {
                continue;
            }

            $jours = $this->jours($demande->getType(), max($demande->getDebut(), $depuis), $demande->getFin());
            $demande->enAttente() ? $enAttente += $jours : $pris += $jours;
        }

        $finPeriode = $this->debutPeriode($au)->modify('+1 year');
        $aPrendre = max(0.0, round($precedents - $pris, 2));

        return [
            'restant' => round($precedents + $enCours - $pris, 2),
            'precedents' => round($precedents, 2),
            'en_cours' => $enCours,
            'pris' => round($pris, 2),
            'en_attente' => $enAttente,
            'a_prendre' => $aPrendre,
            'avant_le' => $finPeriode->modify('-1 day'),
            'rappel' => $aPrendre > 0 && $au >= $finPeriode->modify(\sprintf('-%d months', $this->regles()->moisRappel)),
        ];
    }

    /**
     * Jours de congés payés restants, sans déduire ceux pris à partir de $avant. Null si le solde de départ
     * n'est pas saisi, ou s'il est postérieur.
     */
    public function soldeArrete(Intervenant $intervenant, \DateTimeImmutable $avant): ?float
    {
        if (null === $intervenant->getCongesDepuis() || $intervenant->getCongesDepuis() > $avant) {
            return null;
        }

        $restant = $this->solde($intervenant, $avant)['restant'];

        foreach ($this->demandes->enCoursPour($intervenant) as $demande) {
            if (DemandeConge::CONGES_PAYES === $demande->getType() && !$demande->enAttente() && $demande->getFin() >= $avant) {
                $restant += $this->jours($demande->getType(), max($demande->getDebut(), $avant), $demande->getFin());
            }
        }

        return round($restant, 2);
    }

    /** Partie d'une absence comprise entre deux dates, la seconde exclue. Null si aucun jour n'y est décompté. */
    public function partie(DemandeConge $demande, \DateTimeImmutable $debut, \DateTimeImmutable $avant): ?DemandeConge
    {
        if ($demande->getDebut() >= $avant || $demande->getFin() < $debut) {
            return null;
        }

        $partie = (clone $demande)->setDebut(max($demande->getDebut(), $debut))->setFin(min($demande->getFin(), $avant->modify('-1 day')));

        return $this->joursDe($partie) > 0 ? $partie : null;
    }

    /** Repos compensateur restant, en minutes : une journée prise vaut un cinquième du contrat. */
    public function minutesRepos(Intervenant $intervenant, ?\DateTimeImmutable $avant = null): int
    {
        $jours = 0;

        foreach ($this->demandes->enCoursPour($intervenant) as $demande) {
            if (DemandeConge::REPOS === $demande->getType() && !$demande->enAttente()) {
                $prise = null === $avant ? $demande : $this->partie($demande, $demande->getDebut(), $avant);
                $jours += null === $prise ? 0 : $this->joursDe($prise);
            }
        }

        return $this->validations->minutesReposAcquises($intervenant, $avant) - (int) round($jours * $intervenant->getMinutesContrat() / 5);
    }

    /** Vrai si la demande dépasse ce que le salarié aura acquis à son premier jour d'absence. */
    public function depasseLeSolde(DemandeConge $demande): bool
    {
        $enCours = $demande->enAttente() ? $this->joursDe($demande) : 0;

        if (DemandeConge::REPOS === $demande->getType()) {
            return $enCours * $demande->getIntervenant()->getMinutesContrat() / 5 > $this->minutesRepos($demande->getIntervenant());
        }

        if (DemandeConge::CONGES_PAYES !== $demande->getType()) {
            return false;
        }

        $solde = $this->solde($demande->getIntervenant(), max($demande->getDebut(), $this->clock->now()->setTime(0, 0)));

        return null !== $solde && $enCours > $solde['restant'];
    }

    /** Ce qui empêche d'enregistrer cette absence, ou null. */
    public function obstacle(DemandeConge $demande): ?string
    {
        if ($demande->getDebut()->diff($demande->getFin())->days > 366) {
            return 'Cette absence dure plus d\'un an : vérifiez les dates.';
        }

        if (0 === $this->joursDe($demande)) {
            return 'Ces jours ne sont pas travaillés : il n\'y a rien à demander.';
        }

        foreach ($this->demandes->enCoursPour($demande->getIntervenant()) as $autre) {
            if ($autre !== $demande && $autre->getDebut() <= $demande->getFin() && $autre->getFin() >= $demande->getDebut()) {
                return \sprintf('Une absence existe déjà du %s au %s.', $autre->getDebut()->format('d/m/Y'), $autre->getFin()->format('d/m/Y'));
            }
        }

        return null;
    }

    /** @return list<DemandeConge> Absences acceptées des collègues sur les mêmes jours */
    public function collegues(DemandeConge $demande): array
    {
        return array_values(array_filter(
            $this->demandes->entre($demande->getDebut(), $demande->getFin()),
            static fn (DemandeConge $autre) => $autre->getIntervenant() !== $demande->getIntervenant(),
        ));
    }

    public function deposer(DemandeConge $demande): void
    {
        $this->em->persist($demande);
        $this->em->flush();
    }

    public function decider(DemandeConge $demande, string $statut, string $auteur, ?string $reponse = null): void
    {
        $demande->decider($statut, $auteur, $this->clock->now(), $reponse);
        $this->em->persist($demande);
        $this->em->flush();
    }

    public function debutPeriode(\DateTimeImmutable $jour): \DateTimeImmutable
    {
        $debut = $jour->setDate((int) $jour->format('Y'), $this->regles()->moisDebut, 1)->setTime(0, 0);

        return $debut > $jour ? $debut->modify('-1 year') : $debut;
    }

    /**
     * Jours acquis pour les mois terminés, de $debut compris à $fin non compris. Un mois incomplet compte
     * au prorata. La maladie donne moins de droits, le congé sans solde n'en donne pas.
     *
     * @param list<DemandeConge> $demandes
     */
    private function acquis(array $demandes, \DateTimeImmutable $debut, \DateTimeImmutable $fin, float $deja): float
    {
        $regles = $this->regles();
        $normal = $maladie = 0.0;
        $absences = array_filter($demandes, static fn (DemandeConge $d) => !$d->enAttente()
            && \in_array($d->getType(), [DemandeConge::MALADIE, DemandeConge::SANS_SOLDE], true));

        for ($mois = $debut->modify('first day of this month'); ($suivant = $mois->modify('+1 month')) <= $fin; $mois = $suivant) {
            $joursDuMois = (int) $mois->format('t');

            for ($jour = max($mois, $debut); $jour < $suivant; $jour = $jour->modify('+1 day')) {
                $type = null;

                foreach ($absences as $absence) {
                    if ($absence->couvre($jour)) {
                        $type = $absence->getType();
                    }
                }

                match ($type) {
                    null => $normal += $regles->parMois / $joursDuMois,
                    DemandeConge::MALADIE => $maladie += $regles->parMoisMaladie / $joursDuMois,
                    default => null,
                };
            }
        }

        $coefficient = $regles->enOuvres() ? self::OUVRES_PAR_OUVRABLE : 1;
        $acquis = $deja + ($normal + min($maladie, $regles->maximumMaladie)) * $coefficient;

        return round(min($acquis, max($deja, $regles->maximum * $coefficient)), 2);
    }
}
