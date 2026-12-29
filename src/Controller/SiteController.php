<?php

namespace App\Controller;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Repository\BateauRepository;
use App\Site\Activites;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SiteController extends AbstractController
{
    /** Pages de l'ancien site statique, encore dans les moteurs et les favoris. */
    private const ANCIENNES_PAGES = [
        'Accueil' => 'accueil',
        'Activites' => 'activites',
        'Bateaux' => 'bateaux_liste',
        'Pieces' => 'pieces_liste',
        'Actualites' => 'actualites_liste',
        'Contact' => 'contact',
        'Mentions-legales' => 'mentions_legales',
        'Confidentialite' => 'confidentialite',
        'Cookies' => 'cookies',
    ];

    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(BateauRepository $bateaux, ArticleRepository $articles): Response
    {
        return $this->render('site/accueil.html.twig', [
            'activites' => Activites::TOUTES,
            'bateaux' => \array_slice($bateaux->annonces(), 0, 3),
            'articles' => $articles->publies(3),
        ]);
    }

    #[Route('/activites', name: 'activites', methods: ['GET'])]
    public function activites(): Response
    {
        return $this->render('site/activites.html.twig', ['activites' => Activites::TOUTES]);
    }

    #[Route('/activites/{slug}', name: 'activites_detail', methods: ['GET'])]
    public function activite(string $slug, ArticleRepository $articles): Response
    {
        [$code, $activite] = Activites::parSlug($slug) ?? throw $this->createNotFoundException();

        return $this->render('site/activite.html.twig', [
            'code' => $code,
            'activite' => $activite,
            'articles' => array_filter($articles->publies(), static fn (Article $article) => \in_array($article->getSlug(), $activite['articles'], true)),
            'autres' => array_diff_key(Activites::TOUTES, [$code => true]),
        ]);
    }

    #[Route('/mentions-legales', name: 'mentions_legales', methods: ['GET'])]
    public function mentionsLegales(): Response
    {
        return $this->render('site/legal/mentions.html.twig');
    }

    #[Route('/confidentialite', name: 'confidentialite', methods: ['GET'])]
    public function confidentialite(): Response
    {
        return $this->render('site/legal/confidentialite.html.twig');
    }

    #[Route('/cookies', name: 'cookies', methods: ['GET'])]
    public function cookies(): Response
    {
        return $this->render('site/legal/cookies.html.twig');
    }

    #[Route('/fr/{page}.dc.html', name: 'ancienne_page', methods: ['GET'])]
    public function anciennePage(string $page, Request $request, ArticleRepository $articles): Response
    {
        $article = $request->query->getString('article');

        if ('Actualites' === $page && '' !== $article && $articles->findOneBy(['slug' => $article])) {
            return $this->redirectToRoute('actualites_article', ['slug' => $article], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->redirectToRoute(self::ANCIENNES_PAGES[$page] ?? throw $this->createNotFoundException(), [], Response::HTTP_MOVED_PERMANENTLY);
    }
}
