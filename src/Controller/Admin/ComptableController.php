<?php

namespace App\Controller\Admin;

use App\Service\RelevesMensuels;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/** Relevé du mois à remettre à l'expert-comptable. */
#[Route('/admin/heures/comptable', name: 'admin_heures_comptable', requirements: ['mois' => '\d{4}-(0[1-9]|1[0-2])'], methods: ['GET'])]
class ComptableController extends AbstractController
{
    public function __construct(
        private readonly RelevesMensuels $releves,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: '')]
    public function index(#[MapQueryParameter] string $mois = ''): Response
    {
        // Le relevé se prépare en général au début du mois suivant
        $choisi = \DateTimeImmutable::createFromFormat('!Y-m', $mois) ?: $this->clock->now()->modify('first day of last month');

        return $this->render('admin/heures/comptable.html.twig', $this->releves->pour(min($choisi, $this->clock->now())) + ['aujourdhui' => $this->clock->now()]);
    }

    #[Route('/{mois}.pdf', name: '_pdf')]
    public function pdf(string $mois): Response
    {
        return RepriseController::telechargement($this->releves->pdf($this->passe($mois)), 'application/pdf', "releve-$mois.pdf");
    }

    #[Route('/{mois}.csv', name: '_csv')]
    public function csv(string $mois): Response
    {
        return RepriseController::telechargement($this->releves->csv($this->passe($mois)), 'text/csv; charset=UTF-8', "releve-$mois.csv");
    }

    #[Route('/{mois}-detail.csv', name: '_detail')]
    public function detail(string $mois): Response
    {
        return RepriseController::telechargement($this->releves->csvDetaille($this->passe($mois)), 'text/csv; charset=UTF-8', "releve-$mois-detail.csv");
    }

    private function passe(string $mois): \DateTimeImmutable
    {
        $premier = new \DateTimeImmutable("$mois-01");

        return $premier <= $this->clock->now() ? $premier : throw $this->createNotFoundException();
    }
}
