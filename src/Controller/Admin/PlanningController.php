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
            // Un ancien membre de l'équipe reste visible les semaines où il a travaillé
            'intervenants' => array_filter($intervenants->findBy([], ['prenom' => 'ASC']), static fn ($i) => $i->isActif() || isset($grille[$i->getId()])),
            'a_planifier' => $tickets->parStatuts([Ticket::STATUT_NOUVEAU, Ticket::STATUT_ESTIME]),
        ]);
    }
}
