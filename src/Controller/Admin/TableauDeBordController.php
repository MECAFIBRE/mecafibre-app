<?php

namespace App\Controller\Admin;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\Courriels;
use App\Service\Manutentions;
use App\Service\Planning;
use App\Service\SuiviEquipe;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TableauDeBordController extends AbstractController
{
    #[Route('/admin', name: 'admin_tableau_de_bord', methods: ['GET'])]
    public function index(TicketRepository $tickets, IntervenantRepository $intervenants, Planning $planning, SuiviEquipe $suivi, Manutentions $manutentions, Courriels $courriels, ClockInterface $clock): Response
    {
        $aujourdhui = $clock->now();
        $equipe = $intervenants->actifs();
        $salaries = array_values(array_filter($equipe, static fn (Intervenant $i) => $i->estSalarie()));
        $etats = [];

        foreach ($salaries as $salarie) {
            $etats[$salarie->getId()] = $suivi->etat($salarie);
        }

        return $this->render('admin/tableau_de_bord.html.twig', [
            'aujourdhui' => $aujourdhui,
            'nombres' => $tickets->compterParStatut(),
            'nouveaux' => $tickets->parStatuts([Ticket::STATUT_NOUVEAU], 8),
            'attente_pieces' => $tickets->parStatuts([Ticket::STATUT_ATTENTE_PIECES], 8),
            'standby' => $tickets->parStatuts([Ticket::STATUT_STANDBY], 8),
            'intervenants' => $equipe,
            'etats' => $etats,
            'courriels' => $courriels->etat(),
            'suivi' => $suivi->tableau($salaries),
            'mouvements' => array_merge(...array_column($manutentions->calendrier($aujourdhui, $aujourdhui->setTime(0, 0)->modify('+7 days')), 'mouvements')),
            'semaine' => $planning->semaine($aujourdhui->modify('monday this week')),
        ]);
    }
}
