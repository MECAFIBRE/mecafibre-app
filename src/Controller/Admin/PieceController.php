<?php

namespace App\Controller\Admin;

use App\Entity\Piece;
use App\Form\PieceType;
use App\Repository\PieceRepository;
use App\Service\CataloguePieces;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/pieces', name: 'admin_piece_', requirements: ['id' => Requirement::DIGITS])]
class PieceController extends AbstractController
{
    public function __construct(private readonly CataloguePieces $catalogue)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(PieceRepository $pieces, #[MapQueryParameter] string $q = '', #[MapQueryParameter] int $page = 1): Response
    {
        $resultat = $pieces->pourAdmin($q, $page);

        return $this->render('admin/piece/liste.html.twig', $resultat + [
            'q' => $q,
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / PieceRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/nouvelle', name: 'nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request): Response
    {
        return $this->formulaire(new Piece(), $request);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Piece $piece, Request $request): Response
    {
        return $this->formulaire($piece, $request);
    }

    /** Boutons rapides de la liste. */
    #[Route('/{id}/{action}', name: 'basculer', requirements: ['action' => 'publier|masquer|epuisee|en-stock'], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function basculer(Piece $piece, string $action): Response
    {
        match ($action) {
            'publier', 'masquer' => $piece->setPublie('publier' === $action),
            default => $piece->setDisponible('en-stock' === $action),
        };
        $this->catalogue->enregistrer($piece);

        return $this->versListe();
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Piece $piece): Response
    {
        $this->catalogue->supprimer($piece);
        $this->addFlash('succes', \sprintf('« %s » est supprimée.', $piece->getNom()));

        return $this->versListe();
    }

    private function formulaire(Piece $piece, Request $request): Response
    {
        $form = $this->createForm(PieceType::class, $piece)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->catalogue->enregistrer($piece, $form->get('fichierPhoto')->getData(), $form->get('retirerPhoto')->getData());
            $this->addFlash('succes', \sprintf('« %s » est enregistrée.', $piece->getNom()));

            return $this->versListe();
        }

        return $this->render('admin/piece/formulaire.html.twig', ['form' => $form, 'piece' => $piece]);
    }

    private function versListe(): Response
    {
        return $this->redirectToRoute('admin_piece_liste', [], Response::HTTP_SEE_OTHER);
    }
}
