<?php

namespace App\Entity;

use App\Repository\UtilisateurRepository;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_utilisateur_email', fields: ['email'])]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, BackupCodeInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private ?string $prenomNom = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $creeLe = null;

    /** Secret de l'application d'authentification. Vide tant que le compte n'a pas activé la double authentification. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $secretCode = null;

    /**
     * Codes de secours encore utilisables, quand le téléphone est perdu.
     * La valeur par défaut permet d'ajouter la colonne sans vider les comptes existants.
     *
     * @var list<string>
     */
    #[ORM\Column(options: ['default' => '[]'])]
    private array $codesSecours = [];

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPrenomNom(): ?string
    {
        return $this->prenomNom;
    }

    public function setPrenomNom(string $prenomNom): static
    {
        $this->prenomNom = $prenomNom;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getInitiales(): string
    {
        $morceaux = preg_split('/\s+/', trim((string) $this->prenomNom)) ?: [];
        $initiales = array_map(static fn (string $mot) => mb_strtoupper(mb_substr($mot, 0, 1)), $morceaux);

        return implode('', \array_slice($initiales, 0, 2)) ?: 'MF';
    }

    // Double authentification. Tant qu'un compte n'a pas de secret, il se connecte avec le seul mot de passe :
    // activer le module ne doit enfermer personne dehors.

    public function isTotpAuthenticationEnabled(): bool
    {
        return null !== $this->secretCode && '' !== $this->secretCode;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->getUserIdentifier();
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        if (!$this->isTotpAuthenticationEnabled()) {
            return null;
        }

        // Réglages lus par toutes les applications d'authentification : code à 6 chiffres renouvelé toutes les 30 s
        return new TotpConfiguration((string) $this->secretCode, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function getSecretCode(): ?string
    {
        return $this->secretCode;
    }

    public function setSecretCode(?string $secretCode): static
    {
        $this->secretCode = $secretCode;

        return $this;
    }

    /** @return list<string> */
    public function getCodesSecours(): array
    {
        return $this->codesSecours;
    }

    /** @param list<string> $codes */
    public function setCodesSecours(array $codes): static
    {
        $this->codesSecours = array_values($codes);

        return $this;
    }

    public function isBackupCode(string $code): bool
    {
        return \in_array($code, $this->codesSecours, true);
    }

    public function invalidateBackupCode(string $code): void
    {
        // Un code de secours ne sert qu'une fois
        $this->codesSecours = array_values(array_filter($this->codesSecours, static fn (string $c) => $c !== $code));
    }
}
