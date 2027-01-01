<?php

namespace App\Service;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

/** Changement de mot de passe, et lien signé envoyé par email quand il est oublié. */
class MotsDePasse
{
    private const DUREE = 3600;

    private readonly SignatureHasher $signature;

    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hacheur,
        private readonly EntityManagerInterface $em,
        private readonly Courriels $courriels,
        private readonly UrlGeneratorInterface $adresses,
        private readonly ClockInterface $clock,
        PropertyAccessorInterface $proprietes,
        #[Autowire('%kernel.secret%')] string $secret,
        #[Autowire('%env(DEFAULT_URI)%')] private readonly string $site,
    ) {
        // La signature dépend du mot de passe en cours : dès qu'il change, le lien ne marche plus
        $this->signature = new SignatureHasher($proprietes, ['id', 'password'], $secret, clock: $clock, purpose: 'mot_de_passe_oublie');
    }

    public function changer(Utilisateur $utilisateur, string $nouveau): void
    {
        $utilisateur->setPassword($this->hacheur->hashPassword($utilisateur, $nouveau));
        $this->em->flush();
    }

    public function envoyerLien(string $email): void
    {
        if (!$utilisateur = $this->utilisateurs->parEmail($email)) {
            return;
        }

        $expire = $this->clock->now()->getTimestamp() + self::DUREE;
        $chemin = $this->adresses->generate('mot_de_passe_nouveau', [
            'compte' => $utilisateur->getId(),
            'expire' => $expire,
            'cle' => $this->signature->computeSignatureHash($utilisateur, $expire),
        ]);

        // Adresse du site prise dans les réglages, jamais dans la requête : un visiteur pourrait la falsifier
        $this->courriels->motDePasseOublie($utilisateur, rtrim($this->site, '/').$chemin);
    }

    /** @return ?Utilisateur Rien si le lien est faux, expiré ou déjà utilisé */
    public function compteDuLien(int $compte, int $expire, string $cle): ?Utilisateur
    {
        if (!$utilisateur = $this->utilisateurs->find($compte)) {
            return null;
        }

        try {
            $this->signature->verifySignatureHash($utilisateur, $expire, $cle);
        } catch (ExpiredSignatureException|InvalidSignatureException) {
            return null;
        }

        return $utilisateur;
    }
}
