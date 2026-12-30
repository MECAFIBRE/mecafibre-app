<?php

namespace App\Entity;

use App\Repository\PointageSecoursRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pointage fait sur la tablette pendant une coupure, sans code personnel puisque le serveur ne
 * pouvait pas le vérifier. Il ne compte qu'une fois accepté par un responsable.
 */
#[ORM\Entity(repositoryClass: PointageSecoursRepository::class)]
#[ORM\Index(name: 'idx_pointage_secours_statut', fields: ['statut'])]
#[ORM\UniqueConstraint(name: 'uniq_pointage_secours_cle', fields: ['cleUnicite'])]
class PointageSecours
{
    public const EN_ATTENTE = 'en_attente';
    public const ACCEPTE = 'accepte';
    public const REFUSE = 'refuse';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Intervenant $intervenant;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column]
    private \DateTimeImmutable $moment;

    #[ORM\Column(length: 64)]
    private string $cleUnicite;

    #[ORM\Column]
    private \DateTimeImmutable $recuLe;

    #[ORM\Column(length: 20)]
    private string $statut = self::EN_ATTENTE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifRefus = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $decidePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    public function __construct(Intervenant $intervenant, string $type, \DateTimeImmutable $moment, string $cleUnicite)
    {
        $this->intervenant = $intervenant;
        $this->type = $type;
        $this->moment = $moment;
        $this->cleUnicite = $cleUnicite;
        $this->recuLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIntervenant(): Intervenant
    {
        return $this->intervenant;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getTypeLibelle(): string
    {
        return Pointage::TYPES[$this->type] ?? $this->type;
    }

    public function getMoment(): \DateTimeImmutable
    {
        return $this->moment;
    }

    public function getCleUnicite(): string
    {
        return $this->cleUnicite;
    }

    public function getRecuLe(): \DateTimeImmutable
    {
        return $this->recuLe;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function enAttente(): bool
    {
        return self::EN_ATTENTE === $this->statut;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function getDecidePar(): ?string
    {
        return $this->decidePar;
    }

    public function getDecideLe(): ?\DateTimeImmutable
    {
        return $this->decideLe;
    }

    public function decider(string $statut, string $responsable, ?string $motifRefus = null): void
    {
        $this->statut = $statut;
        $this->decidePar = $responsable;
        $this->decideLe = new \DateTimeImmutable();
        $this->motifRefus = $motifRefus;
    }
}
