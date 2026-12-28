<?php

namespace App\Controller;

use App\Entity\Piece;
use App\Repository\PieceRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class PiecesController extends AbstractController
{
    #[Route('/pieces', name: 'pieces_liste', methods: ['GET'])]
    public function liste(
        PieceRepository $pieces,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] string $categorie = '',
        #[MapQueryParameter] string $etat = '',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $resultat = $pieces->catalogue($q, $categorie, $etat, $page);

        return $this->render('site/pieces/liste.html.twig', $resultat + [
            'q' => $q,
            'categorie' => $categorie,
            'etat' => $etat,
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / PieceRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/pieces/{slug}', name: 'pieces_fiche', methods: ['GET'])]
    public function fiche(#[MapEntity(mapping: ['slug' => 'slug'])] Piece $piece, PieceRepository $pieces): Response
    {
        // L'admin peut relire une fiche masquée avant de la publier
        if (!$piece->isPublie() && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createNotFoundException();
        }

        return $this->render('site/pieces/fiche.html.twig', ['piece' => $piece, 'voisines' => $pieces->voisines($piece)]);
    }
}
