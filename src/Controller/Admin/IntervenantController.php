<?php

namespace App\Controller\Admin;

use App\Entity\Intervenant;
use App\Form\IntervenantType;
use App\Repository\IntervenantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/equipe', name: 'admin_intervenant_')]
class IntervenantController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(IntervenantRepository $intervenants): Response
    {
        return $this->render('admin/intervenant/liste.html.twig', [
            'intervenants' => $intervenants->findBy([], ['actif' => 'DESC', 'prenom' => 'ASC']),
        ]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, EntityManagerInterface $em): Response
    {
        return $this->formulaire(new Intervenant(), $request, $em);
    }

    #[Route('/{id}', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Intervenant $intervenant, Request $request, EntityManagerInterface $em): Response
    {
        return $this->formulaire($intervenant, $request, $em);
    }

    private function formulaire(Intervenant $intervenant, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(IntervenantType::class, $intervenant)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($intervenant);
            $em->flush();
            $this->addFlash('succes', \sprintf('%s est enregistré.', $intervenant->getPrenom()));

            return $this->redirectToRoute('admin_intervenant_liste', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/intervenant/formulaire.html.twig', ['form' => $form, 'intervenant' => $intervenant]);
    }
}
