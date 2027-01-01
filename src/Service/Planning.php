<?php

namespace App\Service;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Repository\DemandeCongeRepository;
use App\Repository\TicketRepository;
use Symfony\Component\Clock\ClockInterface;

/** Répartit les interventions sur les heures d'ouverture et repère les chevauchements. */
class Planning
{
    public const OUVERTURE = 8;
    public const FERMETURE = 18;
    public const MINUTES_PAR_JOUR = 480;

    /** Au-delà, une intervention ne tient plus dans la fenêtre de recherche ci-dessous. */
    public const DUREE_MAX = 10 * self::MINUTES_PAR_JOUR;

    /** Une intervention de DUREE_MAX s'étale sur moins de 21 jours, week-ends et fériés compris. */
    private const ETALEMENT_MAX = '21 days';

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly DemandeCongeRepository $demandes,
        private readonly JoursOuvres $joursOuvres,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<Segment> */
    public function decouper(\DateTimeImmutable $debut, int $minutes): array
    {
        $segments = [];
        $debut = $this->heureOuverte($debut);

        while ($minutes > 0) {
            $fermeture = $debut->setTime(self::FERMETURE, 0);
            $disponible = intdiv($fermeture->getTimestamp() - $debut->getTimestamp(), 60);
            $duree = min($minutes, self::MINUTES_PAR_JOUR, $disponible);
            $segments[] = new Segment($debut, $debut->modify("+$duree minutes"));
            $minutes -= $duree;
            $debut = $this->heureOuverte($debut->modify('+1 day')->setTime(self::OUVERTURE, 0));
        }

        return $segments;
    }

    /** @return list<Segment> */
    public function segments(Ticket $ticket): array
    {
        if (null === $ticket->getDebutPrevu() || null === $ticket->getDureeEstimee()) {
            return [];
        }

        return $this->decouper($ticket->getDebutPrevu(), $ticket->getDureeEstimee());
    }

    public function conflit(Intervenant $intervenant, \DateTimeImmutable $debut, int $minutes, ?Ticket $saufTicket = null): ?Occupation
    {
        $voulus = $this->decouper($debut, $minutes);
        $fin = end($voulus)->fin;
        $occupes = $this->tickets->occupantLePlanning($debut->modify('-'.self::ETALEMENT_MAX), $fin, $intervenant);

        return $this->premierChevauchement($voulus, $this->occupations($occupes, $saufTicket));
    }

    /** Absence acceptée qui tombe sur l'un des jours de cette intervention. */
    public function absence(Intervenant $intervenant, \DateTimeImmutable $debut, int $minutes): ?DemandeConge
    {
        return $this->premiereAbsence($this->decouper($debut, $minutes), $this->absencesAcceptees($intervenant));
    }

    /** @return list<Occupation> Interventions prévues pour une personne entre deux jours compris, une fois chacune */
    public function pendant(Intervenant $intervenant, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $apres = $fin->setTime(0, 0)->modify('+1 day');
        $prevues = [];

        foreach ($this->occupations($this->tickets->occupantLePlanning($debut->modify('-'.self::ETALEMENT_MAX), $apres, $intervenant), null) as $occupation) {
            if ($occupation->segment->debut >= $debut && $occupation->segment->debut < $apres) {
                $prevues[$occupation->ticket->getId()] ??= $occupation;
            }
        }

        return array_values($prevues);
    }

    /**
     * Absences acceptées ou demandées, du premier jour compris au dernier non compris.
     *
     * @return array<int, array<string, DemandeConge>> Par intervenant puis par jour (Y-m-d)
     */
    public function absences(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $grille = [];

        foreach ($this->demandes->entre($debut, $fin->modify('-1 day'), [DemandeConge::ACCEPTEE, DemandeConge::EN_ATTENTE]) as $demande) {
            for ($jour = max($debut, $demande->getDebut()); $jour < $fin && $jour <= $demande->getFin(); $jour = $jour->modify('+1 day')) {
                if ($this->joursOuvres->estOuvre($jour)) {
                    $grille[$demande->getIntervenant()->getId()][$jour->format('Y-m-d')] = $demande;
                }
            }
        }

        return $grille;
    }

    /**
     * Premier créneau à partir de maintenant, sur trois mois, où une équipe est présente et libre au complet.
     *
     * @param list<list<Intervenant>> $equipes Équipes possibles
     */
    public function premierCreneau(array $equipes, int $minutes, ?Ticket $saufTicket = null): ?Creneau
    {
        $maintenant = $this->clock->now();
        $limite = $maintenant->modify('+3 months');
        $candidats = [];

        foreach ($equipes as $equipe) {
            $candidats[] = [$equipe, ...$this->indisponibilites($equipe, $maintenant, $limite, $saufTicket)];
        }

        for ($jour = $this->joursOuvres->prochain($maintenant); $jour < $limite; $jour = $this->joursOuvres->prochain($jour->modify('+1 day'))) {
            for ($minute = self::OUVERTURE * 60; $minute < self::FERMETURE * 60; $minute += 30) {
                $debut = $jour->setTime(0, $minute);
                $segments = $this->decouper($debut, $minutes);

                // Une intervention d'une journée ou moins n'est pas coupée en deux
                if ($debut < $maintenant || ($minutes <= self::MINUTES_PAR_JOUR && \count($segments) > 1)) {
                    continue;
                }

                foreach ($candidats as [$equipe, $occupations, $absences]) {
                    if (null === $this->premierChevauchement($segments, $occupations) && null === $this->premiereAbsence($segments, $absences)) {
                        return new Creneau($equipe, $debut);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Début possible ce jour-là pour toute l'équipe : l'heure voulue si elle est libre, sinon la première libre.
     *
     * @param list<Intervenant> $equipe
     */
    public function debutLibre(array $equipe, \DateTimeImmutable $jour, int $minutes, ?\DateTimeImmutable $heureVoulue = null, ?Ticket $saufTicket = null): ?\DateTimeImmutable
    {
        $jour = $jour->setTime(0, 0);
        $maintenant = $this->clock->now();
        [$occupations, $absences] = $this->indisponibilites($equipe, $jour, $jour->modify('+1 day'), $saufTicket);
        $libre = fn (array $segments) => null === $this->premierChevauchement($segments, $occupations) && null === $this->premiereAbsence($segments, $absences);

        if (null !== $heureVoulue) {
            $debut = $jour->setTime((int) $heureVoulue->format('G'), (int) $heureVoulue->format('i'));

            if ($libre($this->decouper($debut, $minutes))) {
                return $debut;
            }
        }

        for ($minute = self::OUVERTURE * 60; $minute < self::FERMETURE * 60; $minute += 30) {
            $debut = $jour->setTime(0, $minute);

            if ($debut < $maintenant && $jour->format('Y-m-d') === $maintenant->format('Y-m-d')) {
                continue;
            }

            $segments = $this->decouper($debut, $minutes);

            if (($minutes > self::MINUTES_PAR_JOUR || 1 === \count($segments)) && $libre($segments)) {
                return $debut;
            }
        }

        return null;
    }

    /**
     * Interventions d'une semaine, rangées par intervenant puis par jour (Y-m-d).
     *
     * @return array<int, array<string, list<Occupation>>>
     */
    public function semaine(\DateTimeImmutable $lundi): array
    {
        return $this->periode($lundi, $lundi->modify('+7 days'));
    }

    /**
     * Interventions du premier jour compris au dernier non compris, rangées par intervenant puis par jour (Y-m-d).
     *
     * @return array<int, array<string, list<Occupation>>>
     */
    public function periode(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $debut = $debut->setTime(0, 0);
        $fin = $fin->setTime(0, 0);
        $grille = [];

        foreach ($this->tickets->auPlanning($debut->modify('-'.self::ETALEMENT_MAX), $fin) as $ticket) {
            foreach ($this->segments($ticket) as $segment) {
                if ($segment->debut >= $debut && $segment->debut < $fin) {
                    foreach ($ticket->getIntervenants() as $intervenant) {
                        $grille[$intervenant->getId()][$segment->debut->format('Y-m-d')][] = new Occupation($ticket, $segment);
                    }
                }
            }
        }

        foreach ($grille as &$jours) {
            foreach ($jours as &$blocs) {
                usort($blocs, static fn (Occupation $a, Occupation $b) => $a->segment->debut <=> $b->segment->debut);
            }
        }

        return $grille;
    }

    /**
     * @param list<Intervenant> $equipe
     *
     * @return array{list<Occupation>, list<DemandeConge>}
     */
    private function indisponibilites(array $equipe, \DateTimeImmutable $du, \DateTimeImmutable $au, ?Ticket $saufTicket): array
    {
        $occupations = $absences = [];

        foreach ($equipe as $intervenant) {
            $occupes = $this->tickets->occupantLePlanning($du->modify('-'.self::ETALEMENT_MAX), $au->modify('+'.self::ETALEMENT_MAX), $intervenant);
            array_push($occupations, ...$this->occupations($occupes, $saufTicket));
            array_push($absences, ...$this->absencesAcceptees($intervenant));
        }

        return [$occupations, $absences];
    }

    /** @return list<DemandeConge> */
    private function absencesAcceptees(Intervenant $intervenant): array
    {
        return array_values(array_filter($this->demandes->enCoursPour($intervenant), static fn (DemandeConge $d) => !$d->enAttente()));
    }

    /**
     * @param list<Segment>      $segments
     * @param list<DemandeConge> $absences
     */
    private function premiereAbsence(array $segments, array $absences): ?DemandeConge
    {
        return array_find($absences, static fn (DemandeConge $absence) => array_any($segments, static fn (Segment $s) => $absence->couvre($s->debut->setTime(0, 0))));
    }

    private function heureOuverte(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        if ((int) $moment->format('G') >= self::FERMETURE) {
            $moment = $moment->modify('+1 day')->setTime(self::OUVERTURE, 0);
        } elseif ((int) $moment->format('G') < self::OUVERTURE) {
            $moment = $moment->setTime(self::OUVERTURE, 0);
        }

        return $this->joursOuvres->prochain($moment);
    }

    /**
     * @param iterable<Ticket> $tickets
     *
     * @return list<Occupation>
     */
    private function occupations(iterable $tickets, ?Ticket $saufTicket): array
    {
        $occupations = [];

        foreach ($tickets as $ticket) {
            if ($ticket !== $saufTicket) {
                foreach ($this->segments($ticket) as $segment) {
                    $occupations[] = new Occupation($ticket, $segment);
                }
            }
        }

        return $occupations;
    }

    /**
     * @param list<Segment> $voulus
     * @param list<Occupation> $occupations
     */
    private function premierChevauchement(array $voulus, array $occupations): ?Occupation
    {
        foreach ($occupations as $occupation) {
            foreach ($voulus as $voulu) {
                if ($voulu->chevauche($occupation->segment)) {
                    return $occupation;
                }
            }
        }

        return null;
    }
}
