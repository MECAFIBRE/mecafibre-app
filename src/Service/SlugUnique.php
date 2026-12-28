<?php

namespace App\Service;

use Doctrine\Persistence\ObjectRepository;
use Symfony\Component\String\Slugger\SluggerInterface;

/** Transforme un titre en adresse, avec un numéro si elle est déjà prise. */
class SlugUnique
{
    public function __construct(private readonly SluggerInterface $slugger)
    {
    }

    public function creer(string $titre, ObjectRepository $depot): string
    {
        $base = $this->slugger->slug($titre, '-', 'fr')->lower()->truncate(180)->trim('-')->toString() ?: 'annonce';
        $slug = $base;

        for ($i = 2; $depot->findOneBy(['slug' => $slug]); ++$i) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
