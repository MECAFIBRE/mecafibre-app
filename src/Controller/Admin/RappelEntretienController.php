<?php

namespace App\Controller\Admin;

use App\Entity\Navire;
use App\Entity\RappelEntretien;
use App\Form\RappelEntretienType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/navires', name: 'admin_navire_rappel_', requirements: ['id' => Requirement::DIGITS])]
class RappelEntretienController extends AbstractController
{
    #[Route('/{id}/rappels/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Navire $navire, Request $request, EntityManagerInterface $em): Response
    {
        $rappel = new RappelEntretien($navire);
        $form = $this->createForm(RappelEntretienType::class, $rappel)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($rappel);
            $em->flush();
            $this->addFlash('succes', 'Rappel enregistré.');

            return $this->versNavire($rappel);
        }

        return $this->render('admin/navire/rappel.html.twig', ['form' => $form, 'navire' => $navire]);
    }

    #[Route('/rappels/{id}/fait', name: 'fait', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function fait(RappelEntretien $rappel, EntityManagerInterface $em, ClockInterface $clock): Response
    {
        $rappel->setFaitLe($clock->now());
        $em->flush();
        $this->addFlash('succes', \sprintf('« %s » est fait. Pensez à créer le rappel suivant si besoin.', $rappel->getLibelle()));

        return $this->versNavire($rappel);
    }

    #[Route('/rappels/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(RappelEntretien $rappel, EntityManagerInterface $em): Response
    {
        $em->remove($rappel);
        $em->flush();

        return $this->versNavire($rappel);
    }

    private function versNavire(RappelEntretien $rappel): Response
    {
        return $this->redirectToRoute('admin_navire_voir', ['id' => $rappel->getNavire()->getId()], Response::HTTP_SEE_OTHER);
    }
}
