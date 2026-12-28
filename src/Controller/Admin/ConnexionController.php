<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class ConnexionController extends AbstractController
{
    #[Route('/admin/connexion', name: 'admin_connexion', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('compte_accueil');
        }

        return $this->render('admin/connexion.html.twig', [
            'dernier_email' => $authentification->getLastUsername(),
            'erreur' => $authentification->getLastAuthenticationError(),
        ]);
    }

    /** Envoie chacun sur son écran après la connexion. */
    #[Route('/compte', name: 'compte_accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->redirectToRoute($this->isGranted('ROLE_ADMIN') ? 'admin_tableau_de_bord' : 'atelier_accueil');
    }

    #[Route('/admin/deconnexion', name: 'admin_deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette route est interceptée par le pare-feu.');
    }
}
