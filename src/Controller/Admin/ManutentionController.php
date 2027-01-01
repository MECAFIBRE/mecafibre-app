<?php

namespace App\Controller\Admin;

use App\Entity\Manutention;
use App\Form\ManutentionType;
use App\Repository\ManutentionRepository;
use App\Repository\NavireRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Mises à terre et mises à flot des bateaux. */
#[Route('/admin/manutentions', name: 'admin_manutention_', requirements: ['id' => Requirement::DIGITS])]
class ManutentionController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(ManutentionRepository $manutentions, ClockInterface $clock): Response
    {
        $maintenant = $clock->now();

        return $this->render('admin/manutention/liste.html.twig', [
            'aujourdhui' => $maintenant->setTime(0, 0),
            'a_terre' => $manutentions->aTerre($maintenant),
            'a_venir' => $manutentions->aVenir($maintenant),
            'terminees' => $manutentions->terminees($maintenant),
        ]);
    }

    #[Route('/nouvelle', name: 'nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, NavireRepository $navires, #[MapQueryParameter] ?int $navire = null): Response
    {
        return $this->formulaire((new Manutention())->setNavire(null === $navire ? null : $navires->find($navire)), $request);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Manutention $manutention, Request $request): Response
    {
        return $this->formulaire($manutention, $request);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Manutention $manutention): Response
    {
        $this->em->remove($manutention);
        $this->em->flush();
        $this->addFlash('succes', \sprintf('Manutention de %s supprimée.', $manutention->getBateau()));

        return $this->redirectToRoute('admin_manutention_liste', [], Response::HTTP_SEE_OTHER);
    }

    private function formulaire(Manutention $manutention, Request $request): Response
    {
        $form = $this->createForm(ManutentionType::class, $manutention)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (null !== $manutention->getNavire()) {
                $manutention->setBateauNom(null);
            }

            $this->em->persist($manutention);
            $this->em->flush();
            $this->addFlash('succes', \sprintf('Manutention de %s enregistrée. Elle est sur le planning.', $manutention->getBateau()));

            return $this->redirectToRoute('admin_manutention_liste', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/manutention/formulaire.html.twig', ['form' => $form, 'manutention' => $manutention]);
    }
}
