<?php

namespace App\Controller;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Site\Activites;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/actualites', name: 'actualites_')]
class ActualitesController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(ArticleRepository $articles, #[MapQueryParameter] string $categorie = ''): Response
    {
        return $this->render('site/actualites/liste.html.twig', ['articles' => $articles->publies(categorie: $categorie), 'categorie' => $categorie]);
    }

    #[Route('/{slug}', name: 'article', methods: ['GET'])]
    public function article(#[MapEntity(mapping: ['slug' => 'slug'])] Article $article, ArticleRepository $articles, ClockInterface $clock): Response
    {
        $enLigne = $article->isPublie() && $article->getDatePublication() <= $clock->now();

        // L'admin peut relire un article masqué ou programmé
        if (!$enLigne && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createNotFoundException();
        }

        return $this->render('site/actualites/article.html.twig', [
            'article' => $article,
            'en_ligne' => $enLigne,
            'activite' => Activites::pourArticle((string) $article->getSlug()),
            'autres' => \array_slice(array_filter($articles->publies(4), static fn (Article $autre) => $autre !== $article), 0, 3),
        ]);
    }
}
