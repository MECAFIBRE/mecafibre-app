<?php

namespace App\Controller\Admin;

use App\Entity\Bateau;
use App\Entity\PhotoBateau;
use App\Form\BateauType;
use App\Repository\BateauRepository;
use App\Service\AnnoncesBateaux;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/admin/bateaux', name: 'admin_bateau_', requirements: ['id' => Requirement::DIGITS, 'photo' => Requirement::DIGITS])]
class BateauController extends AbstractController
{
    public function __construct(private readonly AnnoncesBateaux $annonces)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(BateauRepository $bateaux): Response
    {
        return $this->render('admin/bateau/liste.html.twig', ['bateaux' => $bateaux->pourAdmin()]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $bateau = new Bateau();
        $form = $this->createForm(BateauType::class, $bateau)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->annonces->enregistrer($bateau);
            $this->addFlash('succes', 'Annonce enregistrée. Ajoutez maintenant les photos.');

            return $this->versAnnonce($bateau, 'photos');
        }

        return $this->render('admin/bateau/formulaire.html.twig', ['form' => $form, 'bateau' => $bateau]);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Bateau $bateau, Request $request): Response
    {
        $form = $this->createForm(BateauType::class, $bateau)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->annonces->enregistrer($bateau);
            $this->addFlash('succes', 'Annonce enregistrée.');

            return $this->versAnnonce($bateau);
        }

        return $this->render('admin/bateau/formulaire.html.twig', ['form' => $form, 'bateau' => $bateau]);
    }

    /** Boutons rapides de la liste. */
    #[Route('/{id}/{action}', name: 'basculer', requirements: ['action' => 'publier|masquer|vendu|disponible'], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function basculer(Bateau $bateau, string $action): Response
    {
        match ($action) {
            'publier', 'masquer' => $bateau->setPublie('publier' === $action),
            default => $bateau->setVendu('vendu' === $action),
        };
        $this->annonces->enregistrer($bateau);

        return $this->redirectToRoute('admin_bateau_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Bateau $bateau): Response
    {
        $this->annonces->supprimer($bateau);
        $this->addFlash('succes', \sprintf('« %s » est supprimé.', $bateau->getNom()));

        return $this->redirectToRoute('admin_bateau_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/photos', name: 'photos', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function ajouterPhotos(Bateau $bateau, Request $request, ValidatorInterface $validateur): Response
    {
        $acceptees = [];

        foreach ($request->files->all('photos') as $envoi) {
            if (!$envoi instanceof UploadedFile) {
                continue;
            }

            $erreurs = $validateur->validate($envoi, new Assert\Image(
                maxSize: '10M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                mimeTypesMessage: 'Utilisez une image JPEG, PNG ou WebP.',
            ));

            if (\count($erreurs)) {
                $this->addFlash('erreur', \sprintf('%s : %s', $envoi->getClientOriginalName(), $erreurs->get(0)->getMessage()));
            } else {
                $acceptees[] = $envoi;
            }
        }

        $this->annonces->ajouterPhotos($bateau, $acceptees);

        return $this->versAnnonce($bateau, 'photos');
    }

    #[Route('/{id}/photos/{photo}/placer', name: 'photo_placer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function placerPhoto(Bateau $bateau, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'bateau'])] PhotoBateau $photo, Request $request): Response
    {
        $this->annonces->placerPhoto($photo, $request->getPayload()->getInt('rang'));

        return $this->versAnnonce($bateau, 'photos');
    }

    #[Route('/{id}/photos/{photo}/supprimer', name: 'photo_supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimerPhoto(Bateau $bateau, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'bateau'])] PhotoBateau $photo): Response
    {
        $this->annonces->supprimerPhoto($photo);

        return $this->versAnnonce($bateau, 'photos');
    }

    private function versAnnonce(Bateau $bateau, string $ancre = ''): Response
    {
        return $this->redirectToRoute('admin_bateau_modifier', ['id' => $bateau->getId()] + ($ancre ? ['_fragment' => $ancre] : []), Response::HTTP_SEE_OTHER);
    }
}
