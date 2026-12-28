<?php

namespace App\Service;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Gestes communs aux photos des bateaux, des pièces, des articles et des clients. */
class Galerie
{
    public function __construct(private readonly Filesystem $fichiers, private readonly ValidatorInterface $validateur)
    {
    }

    public static function contrainte(): Assert\Image
    {
        return new Assert\Image(
            maxSize: '10M',
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
            mimeTypesMessage: 'Utilisez une image JPEG, PNG ou WebP.',
        );
    }

    /**
     * @param array<mixed> $envois
     *
     * @return array{0: list<UploadedFile>, 1: list<string>} Images acceptées, puis messages d'erreur.
     */
    public function trier(array $envois): array
    {
        $acceptees = $erreurs = [];

        foreach ($envois as $envoi) {
            if (!$envoi instanceof UploadedFile) {
                continue;
            }

            $violations = $this->validateur->validate($envoi, self::contrainte());

            if (\count($violations)) {
                $erreurs[] = \sprintf('%s : %s', $envoi->getClientOriginalName(), $violations->get(0)->getMessage());
            } else {
                $acceptees[] = $envoi;
            }
        }

        return [$acceptees, $erreurs];
    }

    /** Range une image déjà validée sous un nom imprévisible, et renvoie ce nom. */
    public function ranger(UploadedFile $envoi, string $dossier): string
    {
        $nom = bin2hex(random_bytes(12)).'.'.$envoi->guessExtension();
        $envoi->move($dossier, $nom);

        return $nom;
    }

    /** Prépare une image du dépôt comme un envoi, pour les imports et la démonstration. L'original reste en place. */
    public function copier(string $chemin): UploadedFile
    {
        $copie = $this->fichiers->tempnam(sys_get_temp_dir(), 'photo');
        $this->fichiers->copy($chemin, $copie, true);

        return new UploadedFile($copie, basename($chemin), test: true);
    }

    /** @param iterable<string|null> $noms */
    public function supprimer(string $dossier, iterable $noms): void
    {
        foreach ($noms as $nom) {
            if (null !== $nom) {
                $this->fichiers->remove("$dossier/$nom");
            }
        }
    }

    /**
     * Place une photo au rang donné, en décalant les autres. Le rang 0 est la photo principale.
     *
     * @param iterable<object> $photos Objets ayant une méthode setPosition().
     */
    public function placer(iterable $photos, object $photo, int $rang): void
    {
        $autres = array_values(array_filter([...$photos], static fn (object $p) => $p !== $photo));
        array_splice($autres, max(0, min($rang, \count($autres))), 0, [$photo]);
        $this->numeroter($autres);
    }

    /** @param iterable<object> $photos */
    public function numeroter(iterable $photos): void
    {
        $rang = 0;

        foreach ($photos as $photo) {
            $photo->setPosition($rang++);
        }
    }
}
