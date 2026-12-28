<?php

namespace App\Controller\Admin;

use App\Entity\Demande;
use App\Form\DemandeType;
use App\Repository\DemandeRepository;
use App\Service\Galerie;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Devis, conseils et demandes de pièces. Les interventions arrivent dans les tickets. */
#[Route('/admin/demandes', name: 'admin_demande_', requirements: ['id' => Requirement::DIGITS])]
class DemandeController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(DemandeRepository $demandes, #[MapQueryParameter] string $statut = 'ouvertes', #[MapQueryParameter] int $page = 1): Response
    {
        $resultat = $demandes->pourAdmin($statut, $page);

        return $this->render('admin/demande/liste.html.twig', $resultat + [
            'statut' => $statut,
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / DemandeRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/{id}', name: 'voir', methods: ['GET', 'POST'])]
    public function voir(Demande $demande, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(DemandeType::class, $demande)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('succes', 'Demande mise à jour.');

            return $this->redirectToRoute('admin_demande_liste', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/demande/voir.html.twig', ['demande' => $demande, 'form' => $form]);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Demande $demande, EntityManagerInterface $em, Galerie $galerie, #[Autowire('%dossier_photos_clients%')] string $dossier): Response
    {
        $photos = $demande->getPhotos()->map(static fn ($photo) => $photo->getFichier())->toArray();
        $em->remove($demande);
        $em->flush();
        $galerie->supprimer($dossier, $photos);
        $this->addFlash('succes', 'Demande supprimée, avec ses photos.');

        return $this->redirectToRoute('admin_demande_liste', [], Response::HTTP_SEE_OTHER);
    }
}
