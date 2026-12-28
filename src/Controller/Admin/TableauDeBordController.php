<?php

namespace App\Controller\Admin;

use App\Entity\Ticket;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\Planning;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TableauDeBordController extends AbstractController
{
    #[Route('/admin', name: 'admin_tableau_de_bord', methods: ['GET'])]
    public function index(TicketRepository $tickets, IntervenantRepository $intervenants, Planning $planning, ClockInterface $clock): Response
    {
        $aujourdhui = $clock->now();

        return $this->render('admin/tableau_de_bord.html.twig', [
            'aujourdhui' => $aujourdhui,
            'nombres' => $tickets->compterParStatut(),
            'nouveaux' => $tickets->parStatuts([Ticket::STATUT_NOUVEAU], 8),
            'standby' => $tickets->parStatuts([Ticket::STATUT_STANDBY], 8),
            'intervenants' => $intervenants->actifs(),
            'semaine' => $planning->semaine($aujourdhui->modify('monday this week')),
        ]);
    }
}
