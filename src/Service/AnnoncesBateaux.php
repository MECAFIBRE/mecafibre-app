<?php

namespace App\Service;

use App\Entity\Bateau;
use App\Entity\PhotoBateau;
use App\Repository\BateauRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les bateaux à vendre et garde les fichiers photo en accord avec la base. */
class AnnoncesBateaux
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BateauRepository $bateaux,
        private readonly SlugUnique $slugs,
        private readonly Galerie $galerie,
        #[Autowire('%dossier_photos_bateaux%')]
        private readonly string $dossier,
    ) {
    }

    /** L'adresse de la fiche est fixée à la création, pour que les liens déjà partagés restent valables. */
    public function enregistrer(Bateau $bateau): void
    {
        if (null === $bateau->getSlug()) {
            $bateau->setSlug($this->slugs->creer($bateau->getNom().' '.$bateau->getAnnee(), $this->bateaux));
        }

        $this->em->persist($bateau);
        $this->em->flush();
    }

    public function supprimer(Bateau $bateau): void
    {
        $noms = $bateau->getPhotos()->map(static fn (PhotoBateau $photo) => $photo->getFichier())->toArray();
        $this->em->remove($bateau);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, $noms);
    }

    /** @param iterable<UploadedFile> $envois Images déjà validées. */
    public function ajouterPhotos(Bateau $bateau, iterable $envois): void
    {
        $position = \count($bateau->getPhotos());

        foreach ($envois as $envoi) {
            $bateau->addPhoto((new PhotoBateau())->setFichier($this->galerie->ranger($envoi, $this->dossier))->setPosition($position++));
        }

        $this->em->flush();
    }

    public function supprimerPhoto(PhotoBateau $photo): void
    {
        $bateau = $photo->getBateau();
        $bateau->removePhoto($photo);
        $this->galerie->numeroter($bateau->getPhotos());
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, [$photo->getFichier()]);
    }

    public function placerPhoto(PhotoBateau $photo, int $rang): void
    {
        $this->galerie->placer($photo->getBateau()->getPhotos(), $photo, $rang);
        $this->em->flush();
    }
}
