<?php

namespace App\Controller\Admin;

use App\Entity\Piece;
use App\Entity\PhotoPiece;
use App\Form\PieceType;
use App\Repository\PieceRepository;
use App\Service\CataloguePieces;
use App\Service\Galerie;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/pieces', name: 'admin_piece_', requirements: ['id' => Requirement::DIGITS, 'photo' => Requirement::DIGITS])]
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
        $piece = new Piece();
        $form = $this->createForm(PieceType::class, $piece)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->catalogue->enregistrer($piece);
            $this->addFlash('succes', 'Pièce enregistrée. Ajoutez maintenant les photos.');

            return $this->versPiece($piece, 'photos');
        }

        return $this->render('admin/piece/formulaire.html.twig', ['form' => $form, 'piece' => $piece]);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Piece $piece, Request $request): Response
    {
        $form = $this->createForm(PieceType::class, $piece)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->catalogue->enregistrer($piece);
            $this->addFlash('succes', 'Pièce enregistrée.');

            return $this->versPiece($piece);
        }

        return $this->render('admin/piece/formulaire.html.twig', ['form' => $form, 'piece' => $piece]);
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

        return $this->redirectToRoute('admin_piece_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Piece $piece): Response
    {
        $this->catalogue->supprimer($piece);
        $this->addFlash('succes', \sprintf('« %s » est supprimée.', $piece->getNom()));

        return $this->redirectToRoute('admin_piece_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/photos', name: 'photos', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function ajouterPhotos(Piece $piece, Request $request, Galerie $galerie): Response
    {
        [$acceptees, $erreurs] = $galerie->trier($request->files->all('photos'));
        $this->catalogue->ajouterPhotos($piece, $acceptees);

        foreach ($erreurs as $erreur) {
            $this->addFlash('erreur', $erreur);
        }

        return $this->versPiece($piece, 'photos');
    }

    #[Route('/{id}/photos/{photo}/placer', name: 'photo_placer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function placerPhoto(Piece $piece, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'piece'])] PhotoPiece $photo, Request $request): Response
    {
        $this->catalogue->placerPhoto($photo, $request->getPayload()->getInt('rang'));

        return $this->versPiece($piece, 'photos');
    }

    #[Route('/{id}/photos/{photo}/supprimer', name: 'photo_supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimerPhoto(Piece $piece, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'piece'])] PhotoPiece $photo): Response
    {
        $this->catalogue->supprimerPhoto($photo);

        return $this->versPiece($piece, 'photos');
    }

    private function versPiece(Piece $piece, string $ancre = ''): Response
    {
        return $this->redirectToRoute('admin_piece_modifier', ['id' => $piece->getId()] + ($ancre ? ['_fragment' => $ancre] : []), Response::HTTP_SEE_OTHER);
    }
}
