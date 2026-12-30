<?php

namespace App\Controller\Admin;

use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\PhotoIntervention;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Form\InterventionType;
use App\Repository\InterventionRepository;
use App\Service\Galerie;
use App\Service\Interventions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/navires', name: 'admin_navire_intervention_', requirements: ['id' => Requirement::DIGITS, 'photo' => Requirement::DIGITS])]
class InterventionController extends AbstractController
{
    public function __construct(private readonly Interventions $gestion)
    {
    }

    #[Route('/{id}/interventions/nouvelle', name: 'nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Navire $navire, Request $request, ClockInterface $clock, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->formulaire((new Intervention($navire))->setJour($clock->now()->setTime(0, 0)), $request, $utilisateur);
    }

    /** Ticket terminé : l'intervention est préremplie, l'admin complète puis valide. */
    #[Route('/interventions/ticket/{id}', name: 'valider', methods: ['GET', 'POST'])]
    public function valider(Ticket $ticket, Request $request, InterventionRepository $interventions, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        if ($existante = $interventions->findOneBy(['ticket' => $ticket])) {
            return $this->vers($existante);
        }

        if (Ticket::STATUT_TERMINE !== $ticket->getStatut() || null === $ticket->getNavire()) {
            $this->addFlash('erreur', "Terminez d'abord le ticket et reliez-le à un navire.");

            return $this->redirectToRoute('admin_ticket_voir', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->formulaire($this->gestion->preparer($ticket), $request, $utilisateur);
    }

    #[Route('/interventions/ticket/{id}/ecarter', name: 'ecarter', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function ecarter(Ticket $ticket, EntityManagerInterface $em): Response
    {
        $ticket->setSansIntervention(true);
        $em->flush();
        $this->addFlash('succes', "Ce ticket ne sera plus proposé. Il reste visible dans l'historique du navire.");

        return $this->redirectToRoute('admin_ticket_voir', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/interventions/{id}', name: 'voir', methods: ['GET'])]
    public function voir(Intervention $intervention): Response
    {
        return $this->render('admin/intervention/voir.html.twig', ['intervention' => $intervention, 'contenu' => $this->gestion->contenu($intervention)]);
    }

    #[Route('/interventions/{id}/modifier', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Intervention $intervention, Request $request, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->formulaire($intervention, $request, $utilisateur, $this->gestion->contenu($intervention));
    }

    #[Route('/interventions/{id}/prevu', name: 'prevu', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function prevu(Intervention $intervention, Request $request, EntityManagerInterface $em): Response
    {
        $intervention->setPrevuFait($request->getPayload()->getBoolean('fait'));
        $em->flush();

        return $this->redirectToRoute('admin_navire_voir', ['id' => $intervention->getNavire()->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/interventions/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Intervention $intervention): Response
    {
        $navire = $intervention->getNavire();
        $this->gestion->supprimer($intervention);
        $this->addFlash('succes', 'Intervention supprimée.');

        return $this->redirectToRoute('admin_navire_voir', ['id' => $navire->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/interventions/{id}/photos', name: 'photos', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function ajouterPhotos(Intervention $intervention, Request $request, Galerie $galerie): Response
    {
        $moment = $request->getPayload()->getString('moment');

        if (!isset(PhotoIntervention::MOMENTS[$moment])) {
            throw $this->createNotFoundException();
        }

        [$acceptees, $erreurs] = $galerie->trier($request->files->all('photos'));
        $this->gestion->ajouterPhotos($intervention, $acceptees, $moment);

        foreach ($erreurs as $erreur) {
            $this->addFlash('erreur', $erreur);
        }

        return $this->vers($intervention);
    }

    #[Route('/interventions/{id}/photos/{photo}', name: 'photo', methods: ['GET'])]
    public function photo(#[MapEntity(mapping: ['photo' => 'id', 'id' => 'intervention'])] PhotoIntervention $photo): BinaryFileResponse
    {
        $chemin = $this->gestion->cheminPhoto($photo);

        if (!is_file($chemin)) {
            throw $this->createNotFoundException();
        }

        return $this->file($chemin, disposition: 'inline');
    }

    #[Route('/interventions/{id}/photos/{photo}/supprimer', name: 'photo_supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimerPhoto(Intervention $intervention, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'intervention'])] PhotoIntervention $photo, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $this->gestion->supprimerPhoto($photo, (string) $utilisateur->getPrenomNom());

        return $this->vers($intervention);
    }

    /** @param array<string, string> $avant */
    private function formulaire(Intervention $intervention, Request $request, Utilisateur $utilisateur, array $avant = []): Response
    {
        $form = $this->createForm(InterventionType::class, $intervention)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $heures = $form->get('heures')->getData();
            $this->gestion->enregistrer($intervention, null === $heures ? null : (int) round($heures * 60), (string) $utilisateur->getPrenomNom(), $avant);
            $this->addFlash('succes', $avant ? "Intervention corrigée. L'ancienne version est conservée." : 'Intervention enregistrée. Vous pouvez ajouter les photos.');

            return $this->vers($intervention);
        }

        return $this->render('admin/intervention/formulaire.html.twig', ['form' => $form, 'intervention' => $intervention]);
    }

    private function vers(Intervention $intervention): Response
    {
        return $this->redirectToRoute('admin_navire_intervention_voir', ['id' => $intervention->getId()], Response::HTTP_SEE_OTHER);
    }
}
