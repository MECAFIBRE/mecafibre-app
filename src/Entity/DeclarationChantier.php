<?php

namespace App\Entity;

use App\Repository\DeclarationChantierRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Heures déclarées par un salarié parti directement sur un chantier, sans passer par l'atelier.
 * Tant qu'un responsable ne l'a pas acceptée, une déclaration ne compte pas dans les heures :
 * c'est une demande, pas un pointage.
 */
#[ORM\Entity(repositoryClass: DeclarationChantierRepository::class)]
#[ORM\Index(name: 'idx_declaration_statut', fields: ['statut'])]
class DeclarationChantier
{
    public const EN_ATTENTE = 'en_attente';
    public const ACCEPTEE = 'acceptee';
    public const REFUSEE = 'refusee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Intervenant $intervenant = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $jour = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    private ?\DateTimeImmutable $debut = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    private ?\DateTimeImmutable $fin = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $minutesPause = 0;

    /** Bateau ou lieu du chantier, pour que le responsable sache de quoi il s'agit. */
    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Indiquez le bateau ou le lieu du chantier.')]
    private ?string $chantier = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::EN_ATTENTE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reponse = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $decideePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decideeLe = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $creeLe = null;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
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

    public function getJour(): ?\DateTimeImmutable
    {
        return $this->jour;
    }

    public function setJour(\DateTimeImmutable $jour): static
    {
        $this->jour = $jour;

        return $this;
    }

    public function getDebut(): ?\DateTimeImmutable
    {
        return $this->debut;
    }

    public function setDebut(\DateTimeImmutable $debut): static
    {
        $this->debut = $debut;

        return $this;
    }

    public function getFin(): ?\DateTimeImmutable
    {
        return $this->fin;
    }

    public function setFin(\DateTimeImmutable $fin): static
    {
        $this->fin = $fin;

        return $this;
    }

    public function getMinutesPause(): int
    {
        return $this->minutesPause;
    }

    public function setMinutesPause(int $minutesPause): static
    {
        $this->minutesPause = $minutesPause;

        return $this;
    }

    public function getChantier(): ?string
    {
        return $this->chantier;
    }

    public function setChantier(string $chantier): static
    {
        $this->chantier = $chantier;

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function enAttente(): bool
    {
        return self::EN_ATTENTE === $this->statut;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function setReponse(?string $reponse): static
    {
        $this->reponse = $reponse;

        return $this;
    }

    public function getDecideePar(): ?string
    {
        return $this->decideePar;
    }

    public function setDecideePar(?string $decideePar): static
    {
        $this->decideePar = $decideePar;

        return $this;
    }

    public function getDecideeLe(): ?\DateTimeImmutable
    {
        return $this->decideeLe;
    }

    public function setDecideeLe(?\DateTimeImmutable $decideeLe): static
    {
        $this->decideeLe = $decideeLe;

        return $this;
    }

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    /** Moment exact du début, en recollant le jour déclaré et l'heure déclarée. */
    public function debutComplet(): \DateTimeImmutable
    {
        return $this->jour->setTime((int) $this->debut->format('H'), (int) $this->debut->format('i'));
    }

    public function finComplete(): \DateTimeImmutable
    {
        return $this->jour->setTime((int) $this->fin->format('H'), (int) $this->fin->format('i'));
    }

    public function minutesTravaillees(): int
    {
        $brut = (int) round(($this->finComplete()->getTimestamp() - $this->debutComplet()->getTimestamp()) / 60);

        return max(0, $brut - $this->minutesPause);
    }
}
