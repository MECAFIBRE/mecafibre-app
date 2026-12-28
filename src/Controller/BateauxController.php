<?php

namespace App\Controller;

use App\Entity\Bateau;
use App\Repository\BateauRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/bateaux-a-vendre', name: 'bateaux_')]
class BateauxController extends AbstractController
{
    /** Prix minimum inclus, prix maximum exclu. */
    private const GAMMES = [
        '0-25000' => ['Moins de 25 000 €', 0, 25000],
        '25000-50000' => ['25 000 à 50 000 €', 25000, 50000],
        '50000' => ['50 000 € et plus', 50000, null],
    ];

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(
        BateauRepository $bateaux,
        #[MapQueryParameter] string $type = '',
        #[MapQueryParameter] string $prix = '',
        #[MapQueryParameter] bool $vendus = false,
    ): Response {
        [, $min, $max] = self::GAMMES[$prix] ?? ['', 0, null];

        return $this->render('site/bateaux/liste.html.twig', [
            'bateaux' => $bateaux->annonces($type, $min, $max, $vendus),
            'gammes' => self::GAMMES,
            'type' => $type,
            'prix' => $prix,
            'vendus' => $vendus,
        ]);
    }

    #[Route('/{slug}', name: 'fiche', methods: ['GET'])]
    public function fiche(#[MapEntity(mapping: ['slug' => 'slug'])] Bateau $bateau, BateauRepository $bateaux): Response
    {
        // L'admin peut relire une annonce masquée avant de la publier
        if (!$bateau->isPublie() && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createNotFoundException();
        }

        return $this->render('site/bateaux/fiche.html.twig', [
            'bateau' => $bateau,
            'autres' => \array_slice(array_filter($bateaux->annonces(), static fn (Bateau $autre) => $autre !== $bateau), 0, 3),
        ]);
    }
}
