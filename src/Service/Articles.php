<?php

namespace App\Service;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les actualités et garde leur fichier photo en accord avec la base. */
class Articles
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ArticleRepository $articles,
        private readonly SlugUnique $slugs,
        private readonly Galerie $galerie,
        #[Autowire('%dossier_photos_articles%')]
        private readonly string $dossier,
    ) {
    }

    /** @param UploadedFile|null $photo Image déjà validée, qui remplace la photo actuelle. */
    public function enregistrer(Article $article, ?UploadedFile $photo = null, bool $retirerPhoto = false): void
    {
        $ancienne = $article->getPhoto();

        if (null === $article->getSlug()) {
            $article->setSlug($this->slugs->creer((string) $article->getTitre(), $this->articles));
        }

        if (null !== $photo) {
            $article->setPhoto($this->galerie->ranger($photo, $this->dossier));
        } elseif ($retirerPhoto) {
            $article->setPhoto(null);
        }

        $this->em->persist($article);
        $this->em->flush();

        if ($ancienne !== $article->getPhoto()) {
            $this->galerie->supprimer($this->dossier, [$ancienne]);
        }
    }

    public function supprimer(Article $article): void
    {
        $photo = $article->getPhoto();
        $this->em->remove($article);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, [$photo]);
    }
}
