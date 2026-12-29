<?php

namespace App\Controller;

use App\Repository\ArticleRepository;
use App\Repository\BateauRepository;
use App\Repository\PieceRepository;
use App\Site\Activites;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Fichiers lus par les moteurs de recherche. */
class ReferencementController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(BateauRepository $bateaux, PieceRepository $pieces, ArticleRepository $articles): Response
    {
        $pages = [];

        foreach (['accueil', 'activites', 'bateaux_liste', 'pieces_liste', 'actualites_liste', 'contact'] as $route) {
            $pages[] = [$this->adresse($route), null];
        }

        foreach (Activites::TOUTES as $activite) {
            $pages[] = [$this->adresse('activites_detail', $activite['slug']), null];
        }

        foreach ($bateaux->annonces() as $bateau) {
            $pages[] = [$this->adresse('bateaux_fiche', (string) $bateau->getSlug()), $bateau->getModifieLe()];
        }

        foreach ($pieces->publiees() as $piece) {
            $pages[] = [$this->adresse('pieces_fiche', (string) $piece->getSlug()), $piece->getModifieLe()];
        }

        foreach ($articles->publies(1000) as $article) {
            $pages[] = [$this->adresse('actualites_article', (string) $article->getSlug()), $article->getDatePublication()];
        }

        return $this->render('site/sitemap.xml.twig', ['pages' => $pages], new Response(headers: ['Content-Type' => 'application/xml']));
    }

    /** Le suivi client n'est pas cité ici : ses adresses sont secrètes et la page porte déjà « noindex ». */
    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function robots(): Response
    {
        $lignes = ['User-agent: *', 'Disallow: /admin', 'Disallow: /atelier', '', 'Sitemap: '.$this->adresse('sitemap')];

        return new Response(implode("\n", $lignes)."\n", headers: ['Content-Type' => 'text/plain']);
    }

    private function adresse(string $route, ?string $slug = null): string
    {
        return $this->generateUrl($route, null === $slug ? [] : ['slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
