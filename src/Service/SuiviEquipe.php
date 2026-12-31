<?php

namespace App\Service;

use App\Entity\DeclarationChantier;
use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Repository\DeclarationChantierRepository;
use App\Repository\DemandeCongeRepository;
use App\Repository\PointageRepository;
use App\Repository\PointageSecoursRepository;
use App\Repository\TicketRepository;
use Symfony\Component\Clock\ClockInterface;

/** Situation de l'équipe : qui est là, ce qui attend une décision, et la fiche de chaque salarié. */
class SuiviEquipe
{
    /** Au-delà, une semaine oubliée se retrouve dans les heures ou dans le relevé du mois. */
    private const SEMAINES_RAPPELEES = 6;

    public function __construct(
        private readonly Pointages $pointages,
        private readonly PointageRepository $lignes,
        private readonly PointageSecoursRepository $secours,
        private readonly ValidationsSemaine $validations,
        private readonly AlertesPointage $alertes,
        private readonly Conges $conges,
        private readonly DemandeCongeRepository $demandes,
        private readonly DeclarationChantierRepository $chantiers,
        private readonly TicketRepository $tickets,
        private readonly Planning $planning,
        private readonly JoursOuvres $joursOuvres,
        private readonly Format $format,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array{code: string, texte: string} Ce que fait un salarié en ce moment, d'après ses pointages du jour */
    public function etat(Intervenant $salarie): array
    {
        $jour = $this->clock->now()->setTime(0, 0);
        $pointages = $this->lignes->retenus($salarie, $jour, $jour->modify('+1 day'));
        $dernier = $pointages ? end($pointages) : null;
        $chantier = array_find(
            $this->chantiers->findBy(['intervenant' => $salarie, 'jour' => $jour]),
            static fn (DeclarationChantier $d) => DeclarationChantier::REFUSEE !== $d->getStatut(),
        );

        if (null !== $chantier) {
            return ['code' => 'chantier', 'texte' => 'Sur chantier, '.$chantier->getChantier()];
        }

        if (null !== $dernier) {
            $heure = $this->format->heure($dernier->getMoment());

            return match ($dernier->getType()) {
                Pointage::ARRIVEE => ['code' => 'present', 'texte' => 'Au travail depuis '.$heure],
                Pointage::PAUSE_DEBUT => ['code' => 'pause', 'texte' => 'En pause depuis '.$heure],
                Pointage::PAUSE_FIN => ['code' => 'present', 'texte' => 'Au travail, pause finie à '.$heure],
                default => ['code' => 'parti', 'texte' => 'Départ à '.$heure],
            };
        }

        $absence = array_find($this->demandes->enCoursPour($salarie), static fn (DemandeConge $d) => !$d->enAttente() && $d->couvre($jour));

        return match (true) {
            null !== $absence => ['code' => 'absent', 'texte' => $absence->getFin() > $jour ? "En absence jusqu'au ".$this->format->jour($absence->getFin()) : "En absence aujourd'hui"],
            !$this->joursOuvres->estOuvre($jour) => ['code' => 'parti', 'texte' => 'Jour non travaillé'],
            default => ['code' => 'attendu', 'texte' => 'Arrivée pas encore pointée'],
        };
    }

    /** @return list<\DateTimeImmutable> Semaines terminées avec des heures, que l'admin n'a pas encore validées */
    public function semainesAValider(Intervenant $salarie): array
    {
        $semaines = [];

        for ($i = self::SEMAINES_RAPPELEES; $i > 0; --$i) {
            $lundi = $this->lundi()->modify("-$i weeks");

            if (!$this->validations->pour($salarie, $lundi)?->valideeParLAdmin() && $this->lignes->retenus($salarie, $lundi, $lundi->modify('+7 days'))) {
                $semaines[] = $lundi;
            }
        }

        return $semaines;
    }

    /**
     * @param list<Intervenant> $salaries
     *
     * @return array{a_traiter: list<array{texte: string, route: string, parametres: array<string, string|int>}>, alertes: list<array{intervenant: Intervenant, lundi: \DateTimeImmutable, texte: string}>, compteurs: list<array<string, mixed>>}
     */
    public function tableau(array $salaries): array
    {
        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $aTraiter = $alertes = $compteurs = [];

        foreach ([
            [\count($this->demandes->enAttente()), 'demande de congé à valider', 'demandes de congé à valider', 'admin_conge_liste'],
            [$this->chantiers->nombreEnAttente(), 'déclaration de chantier à valider', 'déclarations de chantier à valider', 'admin_heures_semaine'],
            [\count($this->secours->enAttente()), 'pointage de secours à valider', 'pointages de secours à valider', 'admin_heures_semaine'],
        ] as [$nombre, $un, $plusieurs, $route]) {
            if ($nombre) {
                $aTraiter[] = ['texte' => $nombre.' '.($nombre > 1 ? $plusieurs : $un), 'route' => $route, 'parametres' => []];
            }
        }

        foreach ($salaries as $salarie) {
            $aValider = $this->semainesAValider($salarie);

            foreach ($aValider as $lundi) {
                $aTraiter[] = ['texte' => \sprintf('Semaine de %s du %s à valider', $salarie->getPrenom(), $this->format->jour($lundi)), 'route' => 'admin_heures_semaine', 'parametres' => ['lundi' => $lundi->format('Y-m-d')]];
            }

            // Valider une semaine range ses alertes
            foreach ([...$aValider, $this->lundi()] as $lundi) {
                foreach ($this->alertes->pourLaSemaine($salarie, $lundi) as $alerte) {
                    if ('alerte' === $alerte['niveau']) {
                        $alertes[] = ['intervenant' => $salarie, 'lundi' => $lundi, 'texte' => $alerte['texte']];
                    }
                }
            }

            $compteurs[] = ['intervenant' => $salarie] + $this->compteurs($salarie);
        }

        foreach ($this->demandes->entre($aujourdhui, $aujourdhui->modify('+3 months')) as $absence) {
            foreach ($this->planning->pendant($absence->getIntervenant(), max($absence->getDebut(), $aujourdhui), $absence->getFin()) as $prevu) {
                $aTraiter[] = [
                    'texte' => \sprintf('%s : intervention prévue %s pour %s, pendant son absence', $prevu->ticket->getBateauNom(), $this->format->jour($prevu->segment->debut), $absence->getIntervenant()->getPrenom()),
                    'route' => 'admin_ticket_voir',
                    'parametres' => ['id' => $prevu->ticket->getId()],
                ];
            }
        }

        return ['a_traiter' => $aTraiter, 'alertes' => $alertes, 'compteurs' => $compteurs];
    }

    /** @return array{semaine: array{travaillees: int, contrat: int, ecart: int}, mois: int, solde: ?array<string, mixed>, repos: int} */
    public function compteurs(Intervenant $salarie): array
    {
        $mois = $this->clock->now()->modify('first day of this month')->setTime(0, 0);

        return [
            'semaine' => $this->pointages->semaine($salarie, $this->lundi()),
            'mois' => $this->pointages->minutesTravaillees($salarie, $mois, $mois->modify('+1 month')),
            'solde' => $this->conges->solde($salarie),
            'repos' => $this->conges->minutesRepos($salarie),
        ];
    }

    /** @return array<string, mixed> Heures, congés et tickets d'une seule personne, pour la semaine demandée */
    public function fiche(Intervenant $intervenant, string $semaine = ''): array
    {
        $jour = $this->clock->now()->setTime(0, 0);
        $lundi = (\DateTimeImmutable::createFromFormat('!Y-m-d', $semaine) ?: $jour)->modify('monday this week');
        $lundi = min($lundi, $this->lundi());
        $demandes = $this->demandes->enCoursPour($intervenant);
        $journees = [];

        for ($i = 0; $i < 7; ++$i) {
            $date = $lundi->modify("+$i days");
            $journees[] = $this->pointages->journee($intervenant, $date) + [
                'jour' => $date,
                'ouvre' => $this->joursOuvres->estOuvre($date),
                'absence' => array_find($demandes, static fn (DemandeConge $d) => !$d->enAttente() && $d->couvre($date)),
            ];
        }

        return [
            'intervenant' => $intervenant,
            'aujourdhui' => $jour,
            'lundi' => $lundi,
            'semaine_courante' => $lundi == $this->lundi(),
            'journees' => $journees,
            'semaine' => $this->pointages->semaine($intervenant, $lundi),
            'validation' => $this->validations->pour($intervenant, $lundi),
            'compteurs' => $this->compteurs($intervenant),
            'absences' => array_values(array_filter($demandes, static fn (DemandeConge $d) => $d->getFin() >= $jour)),
            'tickets' => $this->tickets->pourAtelier($intervenant, $this->clock->now()),
        ];
    }

    private function lundi(): \DateTimeImmutable
    {
        return $this->clock->now()->modify('monday this week')->setTime(0, 0);
    }
}
