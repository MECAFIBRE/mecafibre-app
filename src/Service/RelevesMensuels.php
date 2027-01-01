<?php

namespace App\Service;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Repository\DeclarationChantierRepository;
use App\Repository\DemandeCongeRepository;
use App\Repository\IntervenantRepository;
use App\Repository\PointageSecoursRepository;
use Symfony\Component\Clock\ClockInterface;
use Twig\Environment;

/**
 * Heures, absences et soldes d'un mois, pour l'expert-comptable.
 *
 * Les heures au-delà du contrat se comptent par semaine entière. Une semaine à cheval sur deux mois
 * est rattachée au mois où elle se termine, pour n'être comptée qu'une fois.
 */
class RelevesMensuels
{
    public function __construct(
        private readonly IntervenantRepository $intervenants,
        private readonly Pointages $pointages,
        private readonly ValidationsSemaine $validations,
        private readonly Conges $conges,
        private readonly DemandeCongeRepository $demandes,
        private readonly DeclarationChantierRepository $chantiers,
        private readonly PointageSecoursRepository $secours,
        private readonly JoursOuvres $joursOuvres,
        private readonly Documents $documents,
        private readonly Format $format,
        private readonly Environment $twig,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{mois: \DateTimeImmutable, arrete_au: \DateTimeImmutable, lignes: list<array<string, mixed>>, a_verifier: list<array{texte: string, route: string, parametres: array<string, string|int>}>}
     */
    public function pour(\DateTimeImmutable $mois): array
    {
        $premier = $mois->modify('first day of this month')->setTime(0, 0);
        $suivant = $premier->modify('+1 month');
        // Le mois en cours s'arrête à aujourd'hui
        $fin = min($suivant, $this->clock->now()->modify('+1 day')->setTime(0, 0));
        $lignes = $aVerifier = [];

        if ($this->clock->now() < $suivant) {
            $aVerifier[] = $this->point("Le mois n'est pas terminé : les chiffres vont encore changer.", 'admin_heures_semaine');
        }

        foreach ($this->intervenants->findBy(['type' => Intervenant::TYPE_SALARIE], ['prenom' => 'ASC']) as $salarie) {
            $ligne = $this->ligne($salarie, $premier, $suivant, $fin);

            // Un salarié parti pendant le mois doit figurer sur le relevé
            if ($salarie->isActif() || $ligne['minutes'] || $ligne['absences']) {
                $lignes[] = $ligne;
                array_push($aVerifier, ...$this->aVerifier($ligne, $premier, $suivant));
            }
        }

        return ['mois' => $premier, 'arrete_au' => $fin->modify('-1 day'), 'lignes' => $lignes, 'a_verifier' => $aVerifier];
    }

    public function pdf(\DateTimeImmutable $mois): string
    {
        return $this->documents->pdf($this->pagePdf($mois));
    }

    public function pagePdf(\DateTimeImmutable $mois): string
    {
        return $this->twig->render('admin/heures/comptable.pdf.html.twig', $this->pour($mois) + ['date' => $this->clock->now()]);
    }

    /** Une ligne par salarié. Les heures sont en décimal : 7,50 pour 7 h 30. */
    public function csv(\DateTimeImmutable $mois): string
    {
        $releve = $this->pour($mois);
        $lignes = [[
            'Mois', 'Salarié', 'Heures travaillées', 'Heures mensuelles du contrat', 'Jours travaillés', 'Heures au-delà du contrat', 'Repos compensateur crédité (heures)',
            ...array_map(static fn (string $type) => $type.' (jours)', array_values(DemandeConge::TYPES)),
            'Dates des absences', 'Solde de congés payés (jours)', 'Solde de repos compensateur (heures)',
        ]];

        foreach ($releve['lignes'] as $ligne) {
            $lignes[] = [
                $releve['mois']->format('m/Y'), $ligne['intervenant']->getPrenom(), $this->decimal($ligne['minutes']), $this->decimal($ligne['mensuel']), $ligne['jours_travailles'],
                $this->decimal($ligne['au_dela']), $this->decimal($ligne['repos_credite']),
                ...array_map(static fn (string $type) => $ligne['jours_absence'][$type] ?? 0, array_keys(DemandeConge::TYPES)),
                implode(' / ', array_map(fn (DemandeConge $a) => \sprintf('%s du %s au %s', $a->getTypeLibelle(), $a->getDebut()->format('d/m/Y'), $a->getFin()->format('d/m/Y')), $ligne['absences'])),
                null === $ligne['solde'] ? '' : str_replace('.', ',', (string) $ligne['solde']), $this->decimal($ligne['repos']),
            ];
        }

        return $this->documents->csv($lignes);
    }

    /** Une ligne par salarié et par jour travaillé ou d'absence. */
    public function csvDetaille(\DateTimeImmutable $mois): string
    {
        $lignes = [['Date', 'Salarié', 'Arrivée', 'Départ', 'Pause (heures)', 'Heures travaillées', 'Absence']];

        foreach ($this->pour($mois)['lignes'] as $ligne) {
            foreach ($ligne['jours'] as $jour) {
                $lignes[] = [
                    $jour['jour']->format('d/m/Y'), $ligne['intervenant']->getPrenom(), $jour['arrivee']?->format('H:i'), $jour['depart']?->format('H:i'),
                    $this->decimal($jour['pause']), $this->decimal($jour['minutes']), $jour['absence']?->getTypeLibelle(),
                ];
            }
        }

        return $this->documents->csv($lignes);
    }

    /** @return array<string, mixed> */
    private function ligne(Intervenant $salarie, \DateTimeImmutable $premier, \DateTimeImmutable $suivant, \DateTimeImmutable $fin): array
    {
        $absences = $joursAbsence = $jours = $semaines = [];

        foreach ($this->demandes->enCoursPour($salarie) as $demande) {
            if (!$demande->enAttente() && null !== $partie = $this->conges->partie($demande, $premier, $suivant)) {
                $absences[] = $partie;
                $joursAbsence[$partie->getType()] = ($joursAbsence[$partie->getType()] ?? 0) + $this->conges->joursDe($partie);
            }
        }

        for ($jour = $premier; $jour < $suivant; $jour = $jour->modify('+1 day')) {
            $journee = $this->pointages->journee($salarie, $jour);
            $absence = $this->joursOuvres->estOuvre($jour) ? array_find($absences, static fn (DemandeConge $a) => $a->couvre($jour)) : null;

            if ($journee['pointages'] || $absence) {
                $jours[] = $journee + ['jour' => $jour, 'absence' => $absence];
            }
        }

        for ($lundi = $premier->modify('monday this week'); $lundi->modify('+6 days') < $suivant; $lundi = $lundi->modify('+7 days')) {
            if (!$this->validations->validable($lundi)) {
                break;
            }

            $validation = $this->validations->pour($salarie, $lundi);
            $validee = $validation?->valideeParLAdmin() ?? false;
            $pointees = $this->pointages->semaine($salarie, $lundi)['travaillees'];
            $minutes = $validee ? $validation->getMinutesTravaillees() : $pointees;
            $semaines[] = [
                'lundi' => $lundi,
                'minutes' => $minutes,
                'au_dela' => max(0, $minutes - $salarie->getMinutesContrat()),
                'repos' => $validee ? $validation->getMinutesRepos() : 0,
                'validee' => $validee,
                'corrigee' => $validee && $minutes !== $pointees,
            ];
        }

        return [
            'intervenant' => $salarie,
            'minutes' => array_sum(array_column($jours, 'minutes')),
            'mensuel' => (int) round($salarie->getMinutesContrat() * 52 / 12),
            'jours_travailles' => \count(array_filter($jours, static fn (array $j) => $j['minutes'] > 0)),
            'jours' => $jours,
            'semaines' => $semaines,
            'au_dela' => array_sum(array_column($semaines, 'au_dela')),
            'repos_credite' => array_sum(array_column($semaines, 'repos')),
            'absences' => $absences,
            'jours_absence' => $joursAbsence,
            'solde' => $this->conges->soldeArrete($salarie, $fin),
            'repos' => $this->conges->minutesRepos($salarie, $fin),
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return list<array{texte: string, route: string, parametres: array<string, string|int>}>
     */
    private function aVerifier(array $ligne, \DateTimeImmutable $premier, \DateTimeImmutable $suivant): array
    {
        $salarie = $ligne['intervenant'];
        $prenom = $salarie->getPrenom();
        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $points = [];

        foreach ($ligne['semaines'] as $semaine) {
            $texte = match (true) {
                $semaine['corrigee'] => \sprintf('%s : la semaine du %s a été corrigée après sa validation. Le total validé est gardé.', $prenom, $this->format->jour($semaine['lundi'])),
                !$semaine['validee'] && $semaine['minutes'] > 0 => \sprintf("%s : la semaine du %s n'est pas validée.", $prenom, $this->format->jour($semaine['lundi'])),
                default => null,
            };

            if (null !== $texte) {
                $points[] = $this->point($texte, 'admin_heures_semaine', ['lundi' => $semaine['lundi']->format('Y-m-d')]);
            }
        }

        foreach ($ligne['jours'] as $jour) {
            if ($jour['arrivee'] && !$jour['depart'] && $jour['jour'] < $aujourdhui) {
                $points[] = $this->point(\sprintf('%s : départ non pointé le %s.', $prenom, $this->format->jour($jour['jour'])), 'admin_heures_semaine', ['lundi' => $jour['jour']->modify('monday this week')->format('Y-m-d')]);
            }
        }

        $chantiers = array_filter($this->chantiers->enAttente(), static fn ($d) => $d->getIntervenant() === $salarie && $d->getJour() >= $premier && $d->getJour() < $suivant);

        if ($chantiers || $this->secours->enAttentePour($salarie, $premier, $suivant)) {
            $points[] = $this->point(\sprintf('%s : des heures de chantier ou des pointages de secours attendent votre accord.', $prenom), 'admin_heures_semaine');
        }

        foreach ($this->demandes->enCoursPour($salarie) as $demande) {
            if ($demande->enAttente() && null !== $this->conges->partie($demande, $premier, $suivant)) {
                $points[] = $this->point(\sprintf('%s : une demande de congé du mois attend votre réponse.', $prenom), 'admin_conge_liste');
            }
        }

        if (null === $salarie->getCongesDepuis()) {
            $points[] = $this->point(\sprintf("%s : le solde de congés de départ n'est pas renseigné.", $prenom), 'admin_conge_solde', ['id' => $salarie->getId()]);
        }

        return $points;
    }

    /**
     * @param array<string, string|int> $parametres
     *
     * @return array{texte: string, route: string, parametres: array<string, string|int>}
     */
    private function point(string $texte, string $route, array $parametres = []): array
    {
        return ['texte' => $texte, 'route' => $route, 'parametres' => $parametres];
    }

    private function decimal(int $minutes): string
    {
        return number_format($minutes / 60, 2, ',', '');
    }
}
