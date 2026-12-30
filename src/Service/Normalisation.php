<?php

namespace App\Service;

use function Symfony\Component\String\u;

/** Formes comparables des noms, immatriculations et téléphones, sans changer ce que la personne a saisi. */
final class Normalisation
{
    /** « ST C30893 » et « st-c30893 » donnent la même chose, comme « Étoile » et « etoile ». */
    public static function texte(?string $texte): string
    {
        return u($texte ?? '')->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '')->toString();
    }

    /** Les numéros français écrits avec l'indicatif 33 retrouvent leur zéro. */
    public static function telephone(?string $telephone): string
    {
        $chiffres = preg_replace('/\D+/', '', str_replace('(0)', '', $telephone ?? '')) ?? '';
        $chiffres = preg_replace('/^00/', '', $chiffres) ?? '';

        return preg_replace('/^33(?=[1-9]\d{8}$)/', '0', $chiffres) ?? '';
    }

    public static function email(?string $email): string
    {
        return mb_strtolower(trim($email ?? ''));
    }
}
