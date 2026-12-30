<?php

namespace App\Controller\Admin;

use App\Repository\DeclarationChantierRepository;
use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Temps passé bateau par bateau, d'après les interventions terminées. */
class HeuresBateauController extends AbstractController
{
    #[Route('/admin/heures/bateaux', name: 'admin_heures_bateaux', methods: ['GET'])]
    public function __invoke(
        Request $request,
        TicketRepository $tickets,
        DeclarationChantierRepository $declarations,
    ): Response {
        $annees = $tickets->anneesTerminees();
        $choix = $request->query->get('annee', 'tout');
        $annee = ctype_digit((string) $choix) ? (int) $choix : null;

        $lignes = $tickets->heuresParBateau($annee);

        return $this->render('admin/heures/bateaux.html.twig', [
            'lignes' => $lignes,
            'total' => array_sum(array_column($lignes, 'minutes')),
            'annees' => $annees,
            'annee' => $annee,
            // Les chantiers déclarés ne portent pas de bateau structuré : ils sont listés à part
            'chantiers' => $declarations->acceptees($annee),
        ]);
    }
}
