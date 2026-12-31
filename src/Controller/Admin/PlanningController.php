<?php

namespace App\Controller\Admin;

use App\Entity\Ticket;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\JoursOuvres;
use App\Service\Planning;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class PlanningController extends AbstractController
{
    #[Route('/admin/planning/mois', name: 'admin_planning_mois', methods: ['GET'])]
    public function mois(Planning $planning, JoursOuvres $joursOuvres, ClockInterface $clock, #[MapQueryParameter] string $mois = ''): Response
    {
        $premier = (\DateTimeImmutable::createFromFormat('!Y-m', $mois) ?: $clock->now()->modify('first day of this month'))->setTime(0, 0);
        $suivant = $premier->modify('+1 month');
        // Un mois qui commence un week-end s'affiche à partir du lundi suivant
        $debut = (int) $premier->format('N') > 5 ? $premier->modify('next monday') : $premier->modify('monday this week');
        $blocs = [];

        foreach ($planning->periode($debut, $suivant->modify('+7 days')) as $parJour) {
            foreach ($parJour as $date => $occupations) {
                foreach ($occupations as $occupation) {
                    // Un travail à plusieurs ne s'affiche qu'une fois dans le mois
                    $blocs[$date][$occupation->ticket->getId()] = $occupation;
                }
            }
        }

        $semaines = $absents = [];

        foreach ($planning->absences($debut, $suivant->modify('+7 days')) as $parJour) {
            foreach ($parJour as $date => $absence) {
                if (!$absence->enAttente()) {
                    $absents[$date][] = $absence->getIntervenant()->getPrenom();
                }
            }
        }

        for ($lundi = $debut; $lundi < $suivant; $lundi = $lundi->modify('+7 days')) {
            $jours = [];

            for ($i = 0; $i < 5; ++$i) {
                $date = $lundi->modify("+$i days");
                $duJour = $blocs[$date->format('Y-m-d')] ?? [];
                usort($duJour, static fn ($a, $b) => $a->segment->debut <=> $b->segment->debut);
                $jours[] = ['date' => $date, 'ferie' => $joursOuvres->estFerie($date), 'blocs' => $duJour, 'absents' => $absents[$date->format('Y-m-d')] ?? []];
            }

            $semaines[] = $jours;
        }

        return $this->render('admin/planning_mois.html.twig', [
            'mois_affiche' => $premier,
            'aujourdhui' => $clock->now(),
            'semaines' => $semaines,
        ]);
    }

    #[Route('/admin/planning', name: 'admin_planning', methods: ['GET'])]
    public function index(
        Planning $planning,
        IntervenantRepository $intervenants,
        TicketRepository $tickets,
        JoursOuvres $joursOuvres,
        ClockInterface $clock,
        #[MapQueryParameter] string $semaine = '',
    ): Response {
        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $semaine) ?: $clock->now();
        $lundi = $jour->modify('monday this week')->setTime(0, 0);
        $grille = $planning->semaine($lundi);
        $jours = [];

        for ($i = 0; $i < 5; ++$i) {
            $date = $lundi->modify("+$i days");
            $jours[] = ['date' => $date, 'ferie' => $joursOuvres->estFerie($date)];
        }

        return $this->render('admin/planning.html.twig', [
            'lundi' => $lundi,
            'aujourdhui' => $clock->now()->format('Y-m-d'),
            'jours' => $jours,
            'grille' => $grille,
            'absences' => $planning->absences($lundi, $lundi->modify('+7 days')),
            // Un ancien membre de l'équipe reste visible les semaines où il a travaillé
            'intervenants' => array_filter($intervenants->findBy([], ['prenom' => 'ASC']), static fn ($i) => $i->isActif() || isset($grille[$i->getId()])),
            'a_planifier' => $tickets->parStatuts([Ticket::STATUT_NOUVEAU, Ticket::STATUT_ESTIME]),
        ]);
    }
}
