<?php

namespace App\Service;

use App\Entity\Intervenant;
use App\Security\CodeAttenduException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

    /** Sans activité pendant ce délai, le code est redemandé. */
    public const SECONDES_IDENTIFIE = 120;

    /** Une note ou une demande peut être longue à écrire : son envoi reste accepté plus longtemps. */
    private const SECONDES_SAISIE = 1200;
    private const SESSION = 'pointage_identifie';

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

    public function identifier(Request $request, Intervenant $intervenant): void
    {
        $request->getSession()->set(self::SESSION, ['intervenant' => $intervenant->getId(), 'vu_a' => time()]);
    }

    public function quitter(Request $request): void
    {
        $request->getSession()->remove(self::SESSION);
    }

    public function estIdentifie(Request $request, Intervenant $intervenant, bool $saisie = false): bool
    {
        $identifie = $request->getSession()->get(self::SESSION);

        return \is_array($identifie)
            && $identifie['intervenant'] === $intervenant->getId()
            && ($identifie['vu_a'] ?? 0) >= time() - ($saisie ? self::SECONDES_SAISIE : self::SECONDES_IDENTIFIE);
    }

    /**
     * Réserve une page au salarié qui vient de taper son code. Chaque page ouverte relance le délai.
     *
     * @param bool $saisie Vrai pour l'envoi d'un formulaire long à remplir
     */
    public function exigerCode(Request $request, Intervenant $intervenant, bool $saisie = false): void
    {
        if (!$this->estReconnue($request) || !$intervenant->peutPointer()) {
            throw new NotFoundHttpException();
        }

        if (!$this->estIdentifie($request, $intervenant, $saisie)) {
            throw new CodeAttenduException($intervenant);
        }

        $this->identifier($request, $intervenant);
    }

    /**
     * Preuve qu'un salarié identifié a ouvert sa page de pointage, jointe à son pointage. Elle permet de recevoir
     * le pointage longtemps après une coupure, alors que la session a expiré.
     */
    public function preuve(Intervenant $intervenant, int $identifieA): string
    {
        return $identifieA.'.'.$this->signature($intervenant, $identifieA);
    }

    /** @return int|null Instant où la page de pointage a été ouverte, ou null si la preuve est fausse */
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
