<?php

namespace App\Controller\Admin;

use App\Entity\Article;
use App\Form\ArticleType;
use App\Repository\ArticleRepository;
use App\Service\Articles;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/actualites', name: 'admin_article_', requirements: ['id' => Requirement::DIGITS])]
class ArticleController extends AbstractController
{
    public function __construct(private readonly Articles $articles)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(ArticleRepository $articles, ClockInterface $clock): Response
    {
        return $this->render('admin/article/liste.html.twig', [
            'articles' => $articles->findBy([], ['datePublication' => 'DESC', 'id' => 'DESC']),
            'maintenant' => $clock->now(),
        ]);
    }

    #[Route('/nouvel-article', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        return $this->formulaire(new Article(), $request);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Article $article, Request $request): Response
    {
        return $this->formulaire($article, $request);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Article $article): Response
    {
        $this->articles->supprimer($article);
        $this->addFlash('succes', \sprintf('« %s » est supprimé.', $article->getTitre()));

        return $this->redirectToRoute('admin_article_liste', [], Response::HTTP_SEE_OTHER);
    }

    private function formulaire(Article $article, Request $request): Response
    {
        $form = $this->createForm(ArticleType::class, $article)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->articles->enregistrer($article, $form->get('fichierPhoto')->getData(), $form->get('retirerPhoto')->getData());
            $this->addFlash('succes', 'Article enregistré.');

            return $this->redirectToRoute('admin_article_modifier', ['id' => $article->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/article/formulaire.html.twig', ['form' => $form, 'article' => $article]);
    }
}
