<?php

namespace App\Service;

use App\Entity\Piece;
use App\Entity\PhotoPiece;
use App\Repository\PieceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les pièces détachées et garde les fichiers photo en accord avec la base. */
class CataloguePieces
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PieceRepository $pieces,
        private readonly SlugUnique $slugs,
        private readonly Galerie $galerie,
        #[Autowire('%dossier_photos_pieces%')]
        private readonly string $dossier,
    ) {
    }

    /** L'adresse de la fiche est fixée à la création, pour que les liens déjà partagés restent valables. */
    public function enregistrer(Piece $piece): void
    {
        if (null === $piece->getSlug()) {
            $piece->setSlug($this->slugs->creer((string) $piece->getNom(), $this->pieces));
        }

        $this->em->persist($piece);
        $this->em->flush();
    }

    public function supprimer(Piece $piece): void
    {
        $noms = $piece->getPhotos()->map(static fn (PhotoPiece $photo) => $photo->getFichier())->toArray();
        $this->em->remove($piece);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, $noms);
    }

    /** @param iterable<UploadedFile> $envois Images déjà validées. */
    public function ajouterPhotos(Piece $piece, iterable $envois): void
    {
        $position = \count($piece->getPhotos());

        foreach ($envois as $envoi) {
            $piece->addPhoto((new PhotoPiece())->setFichier($this->galerie->ranger($envoi, $this->dossier))->setPosition($position++));
        }

        $this->em->flush();
    }

    public function supprimerPhoto(PhotoPiece $photo): void
    {
        $piece = $photo->getPiece();
        $piece->removePhoto($photo);
        $this->galerie->numeroter($piece->getPhotos());
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, [$photo->getFichier()]);
    }

    public function placerPhoto(PhotoPiece $photo, int $rang): void
    {
        $this->galerie->placer($photo->getPiece()->getPhotos(), $photo, $rang);
        $this->em->flush();
    }
}
