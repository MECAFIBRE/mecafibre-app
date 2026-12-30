<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reconnaissance de la tablette de l'atelier. Le secret n'est saisi qu'une fois, par l'adresse
 * d'activation ; l'appareil garde ensuite un témoin. La liste des prénoms n'existe nulle part ailleurs.
 */
class Tablette
{
    private const TEMOIN = 'tablette_atelier';
    private const UN_AN = 31536000;

    public function __construct(
        private readonly string $secretTablette,
        private readonly string $secretApplication,
    ) {
    }

    public function activationPossible(): bool
    {
        return '' !== $this->secretTablette;
    }

    public function secretAttendu(string $propose): bool
    {
        return $this->activationPossible() && hash_equals($this->secretTablette, $propose);
    }

    public function estReconnue(Request $request): bool
    {
        $temoin = (string) $request->cookies->get(self::TEMOIN, '');

        return '' !== $temoin && hash_equals($this->jeton(), $temoin);
    }

    public function memoriser(Response $reponse, Request $request): Response
    {
        // Témoin inaccessible au JavaScript, pour qu'une page piégée ne puisse pas le lire
        $reponse->headers->setCookie(Cookie::create(self::TEMOIN, $this->jeton())
            ->withExpires(time() + self::UN_AN)
            ->withHttpOnly(true)
            ->withSecure($request->isSecure())
            ->withSameSite(Cookie::SAMESITE_LAX)
            ->withPath('/atelier'));

        return $reponse;
    }

    public function oublier(Response $reponse): Response
    {
        $reponse->headers->clearCookie(self::TEMOIN, '/atelier');

        return $reponse;
    }

    /** Le témoin ne contient pas le secret : le lire ne donne pas l'adresse d'activation. */
    private function jeton(): string
    {
        return hash_hmac('sha256', 'tablette-pointage', $this->secretApplication.$this->secretTablette);
    }
}
