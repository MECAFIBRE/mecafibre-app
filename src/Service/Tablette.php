<?php

namespace App\Service;

use App\Entity\Intervenant;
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

    /** Le code saisi reste valable le temps d'appuyer sur un bouton, pas davantage. */
    public const SECONDES_IDENTIFIE = 120;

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

    /**
     * Preuve qu'un salarié vient de taper son code, jointe à son pointage. Elle permet de recevoir
     * le pointage longtemps après une coupure, alors que la session a expiré.
     */
    public function preuve(Intervenant $intervenant, int $identifieA): string
    {
        return $identifieA.'.'.$this->signature($intervenant, $identifieA);
    }

    /** @return int|null Instant où le code a été accepté, ou null si la preuve est fausse */
    public function lirePreuve(Intervenant $intervenant, string $preuve): ?int
    {
        if (!preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/D', $preuve, $parties)) {
            return null;
        }

        $identifieA = (int) $parties[1];

        return hash_equals($this->signature($intervenant, $identifieA), $parties[2]) ? $identifieA : null;
    }

    private function signature(Intervenant $intervenant, int $identifieA): string
    {
        return hash_hmac('sha256', \sprintf('pointage-%d-%d', $intervenant->getId(), $identifieA), $this->jeton());
    }

    /** Le témoin ne contient pas le secret : le lire ne donne pas l'adresse d'activation. */
    private function jeton(): string
    {
        return hash_hmac('sha256', 'tablette-pointage', $this->secretApplication.$this->secretTablette);
    }
}
