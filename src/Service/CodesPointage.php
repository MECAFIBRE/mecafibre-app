<?php

namespace App\Service;

use App\Entity\Intervenant;

/**
 * Codes personnels du pointage. Ils sont hachés comme des mots de passe : ni l'atelier
 * ni la base ne permettent de les relire, et un vol de la base ne les livre pas.
 */
class CodesPointage
{
    public const LONGUEUR = 4;

    public function hacher(string $code): string
    {
        return password_hash($this->normaliser($code), \PASSWORD_DEFAULT);
    }

    public function verifier(Intervenant $intervenant, string $code): bool
    {
        $attendu = $intervenant->getCodePointage();

        if (null === $attendu) {
            return false;
        }

        return password_verify($this->normaliser($code), $attendu);
    }

    public function estValide(string $code): bool
    {
        return 1 === preg_match('/^\d{'.self::LONGUEUR.'}$/', $this->normaliser($code));
    }

    /** @return string Un code tiré au sort, à remettre au salarié puis à oublier */
    public function tirerAuSort(): string
    {
        return str_pad((string) random_int(0, 10 ** self::LONGUEUR - 1), self::LONGUEUR, '0', \STR_PAD_LEFT);
    }

    private function normaliser(string $code): string
    {
        return preg_replace('/\s+/', '', $code) ?? '';
    }
}
