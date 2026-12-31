<?php

namespace App\Controller;

use App\Service\Tablette;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Mise en service de la tablette de l'atelier depuis un compte admin, sans lien secret. */
class TabletteController extends AbstractController
{
    public function __construct(private readonly Tablette $tablette)
    {
    }

    /** Adresse courte à taper. Le témoin de la tablette n'est envoyé que sous /atelier, d'où le relais. */
    #[Route('/pointage', name: 'tablette_raccourci', methods: ['GET'])]
    public function raccourci(): Response
    {
        return $this->redirectToRoute('tablette_ouvrir');
    }

    /** Un appareil inconnu passe d'abord par la connexion (security.yaml). */
    #[Route('/atelier/tablette', name: 'tablette_ouvrir', methods: ['GET'], priority: 1)]
    public function ouvrir(Request $request): Response
    {
        if ($this->tablette->estReconnue($request)) {
            return $this->redirectToRoute('pointage_accueil');
        }

        return $this->redirectToRoute($this->isGranted('ROLE_ADMIN') ? 'admin_intervenant_liste' : 'atelier_accueil');
    }

    #[Route('/admin/equipe/tablette', name: 'admin_tablette_activer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function activer(Request $request, Security $security): Response
    {
        // La tablette reste à l'atelier : elle ne doit pas garder un compte admin ouvert
        $security->logout(false);

        return $this->tablette->memoriser($this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER), $request);
    }
}
