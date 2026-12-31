<?php

namespace App\Entity;

use App\Repository\PointageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un passage de badge. Une ligne n'est jamais modifiée ni supprimée : corriger une erreur
 * crée une nouvelle ligne qui désigne l'ancienne, avec son auteur, sa date et son motif.
 */
#[ORM\Entity(repositoryClass: PointageRepository::class)]
#[ORM\Index(name: 'idx_pointage_moment', fields: ['moment'])]
#[ORM\UniqueConstraint(name: 'uniq_pointage_cle', fields: ['cleUnicite'])]
class Pointage
{
    public const ARRIVEE = 'arrivee';
    public const PAUSE_DEBUT = 'pause_debut';
    public const PAUSE_FIN = 'pause_fin';
    public const DEPART = 'depart';

    public const TYPES = [
        self::ARRIVEE => 'Arrivée',
        self::PAUSE_DEBUT => 'Début de pause',
        self::PAUSE_FIN => 'Fin de pause',
        self::DEPART => 'Départ',
    ];

    public const SOURCE_TABLETTE = 'tablette';
    public const SOURCE_CHANTIER = 'chantier';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_SECOURS = 'secours';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Intervenant $intervenant = null;

    #[ORM\Column(length: 20)]
    private string $type = self::ARRIVEE;

    /** Heure du pointage lui-même, qui peut différer de l'heure d'enregistrement hors connexion. */
    #[ORM\Column]
    private ?\DateTimeImmutable $moment = null;

    #[ORM\Column(length: 20)]
    private string $source = self::SOURCE_TABLETTE;

    /** Qui a enregistré la ligne : le prénom sur la tablette, ou le compte admin en cas de correction. */
    #[ORM\Column(length: 120)]
    private string $saisiPar = '';

    /** Ligne remplacée par celle-ci. L'ancienne reste visible dans l'historique. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $corrige = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motif = null;

    /**
     * Identifiant fabriqué par la tablette. Il empêche le doublon quand un pointage mis de côté
     * hors connexion est envoyé deux fois.
     */
    #[ORM\Column(length: 64)]
    private string $cleUnicite = '';

    #[ORM\Column]
    private ?\DateTimeImmutable $creeLe = null;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
        $this->moment = $this->creeLe;
        $this->cleUnicite = bin2hex(random_bytes(16));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIntervenant(): ?Intervenant
    {
        return $this->intervenant;
    }

    public function setIntervenant(Intervenant $intervenant): static
    {
        $this->intervenant = $intervenant;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getMoment(): ?\DateTimeImmutable
    {
        return $this->moment;
    }

    public function setMoment(\DateTimeImmutable $moment): static
    {
        $this->moment = $moment;

        return $this;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getSaisiPar(): string
    {
        return $this->saisiPar;
    }

    public function setSaisiPar(string $saisiPar): static
    {
        $this->saisiPar = $saisiPar;

        return $this;
    }

    public function getCorrige(): ?self
    {
        return $this->corrige;
    }

    public function setCorrige(?self $corrige): static
    {
        $this->corrige = $corrige;

        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }

    public function getCleUnicite(): string
    {
        return $this->cleUnicite;
    }

    public function setCleUnicite(string $cleUnicite): static
    {
        $this->cleUnicite = $cleUnicite;

        return $this;
    }

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function estUneCorrection(): bool
    {
        return null !== $this->corrige;
    }
}
