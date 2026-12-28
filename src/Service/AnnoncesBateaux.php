<?php

namespace App\Service;

use App\Entity\Bateau;
use App\Entity\PhotoBateau;
use App\Repository\BateauRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/** Enregistre les annonces et garde les fichiers photo en accord avec la base. */
class AnnoncesBateaux
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BateauRepository $bateaux,
        private readonly SluggerInterface $slugger,
        private readonly Filesystem $fichiers,
        #[Autowire('%dossier_photos_bateaux%')]
        private readonly string $dossier,
    ) {
    }

    /** L'adresse de la fiche est fixée à la création, pour que les liens déjà partagés restent valables. */
    public function enregistrer(Bateau $bateau): void
    {
        if (null === $bateau->getSlug()) {
            $base = $this->slugger->slug($bateau->getNom().' '.$bateau->getAnnee(), '-', 'fr')->lower()->truncate(180)->trim('-')->toString() ?: 'bateau';
            $slug = $base;

            for ($i = 2; $this->bateaux->findOneBy(['slug' => $slug]); ++$i) {
                $slug = "$base-$i";
            }

            $bateau->setSlug($slug);
        }

        $this->em->persist($bateau);
        $this->em->flush();
    }

    public function supprimer(Bateau $bateau): void
    {
        $chemins = $bateau->getPhotos()->map($this->chemin(...))->toArray();
        $this->em->remove($bateau);
        $this->em->flush();
        $this->fichiers->remove($chemins);
    }

    /** @param iterable<UploadedFile> $envois Images déjà validées. */
    public function ajouterPhotos(Bateau $bateau, iterable $envois): void
    {
        $position = \count($bateau->getPhotos());

        foreach ($envois as $envoi) {
            $nom = bin2hex(random_bytes(12)).'.'.$envoi->guessExtension();
            $envoi->move($this->dossier, $nom);
            $bateau->addPhoto((new PhotoBateau())->setFichier($nom)->setPosition($position++));
        }

        $this->em->flush();
    }

    public function supprimerPhoto(PhotoBateau $photo): void
    {
        $chemin = $this->chemin($photo);
        $bateau = $photo->getBateau();
        $bateau->removePhoto($photo);
        $this->numeroter($bateau->getPhotos()->getValues());
        $this->em->flush();
        $this->fichiers->remove($chemin);
    }

    /** Place la photo au rang donné, en décalant les autres. Le rang 0 est la photo principale. */
    public function placerPhoto(PhotoBateau $photo, int $rang): void
    {
        $photos = array_values(array_filter($photo->getBateau()->getPhotos()->toArray(), static fn (PhotoBateau $p) => $p !== $photo));
        array_splice($photos, max(0, min($rang, \count($photos))), 0, [$photo]);
        $this->numeroter($photos);
        $this->em->flush();
    }

    /** @param list<PhotoBateau> $photos */
    private function numeroter(array $photos): void
    {
        foreach ($photos as $rang => $photo) {
            $photo->setPosition($rang);
        }
    }

    private function chemin(PhotoBateau $photo): string
    {
        return $this->dossier.'/'.$photo->getFichier();
    }
}
