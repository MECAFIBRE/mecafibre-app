<?php

namespace App\Service;

use App\Entity\Piece;
use App\Repository\PieceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les pièces détachées et garde leur fichier photo en accord avec la base. */
class CataloguePieces
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PieceRepository $pieces,
        private readonly SlugUnique $slugs,
        private readonly Filesystem $fichiers,
        #[Autowire('%dossier_photos_pieces%')]
        private readonly string $dossier,
    ) {
    }

    /** @param UploadedFile|null $photo Image déjà validée, qui remplace la photo actuelle. */
    public function enregistrer(Piece $piece, ?UploadedFile $photo = null, bool $retirerPhoto = false): void
    {
        $ancienne = $piece->getPhoto();

        if (null === $piece->getSlug()) {
            $piece->setSlug($this->slugs->creer((string) $piece->getNom(), $this->pieces));
        }

        if (null !== $photo) {
            $nom = bin2hex(random_bytes(12)).'.'.$photo->guessExtension();
            $photo->move($this->dossier, $nom);
            $piece->setPhoto($nom);
        } elseif ($retirerPhoto) {
            $piece->setPhoto(null);
        }

        $this->em->persist($piece);
        $this->em->flush();

        if ($ancienne !== $piece->getPhoto()) {
            $this->supprimerFichier($ancienne);
        }
    }

    public function supprimer(Piece $piece): void
    {
        $photo = $piece->getPhoto();
        $this->em->remove($piece);
        $this->em->flush();
        $this->supprimerFichier($photo);
    }

    private function supprimerFichier(?string $nom): void
    {
        if (null !== $nom) {
            $this->fichiers->remove($this->dossier.'/'.$nom);
        }
    }
}
