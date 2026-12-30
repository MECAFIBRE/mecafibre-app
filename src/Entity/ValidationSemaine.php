<?php

namespace App\Entity;

use App\Repository\ValidationSemaineRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Validation d'une semaine de pointage : d'abord par le salarié, ensuite par un responsable.
 * Les minutes sont figées au moment de la validation du responsable, pour que les compteurs
 * ne bougent plus si un pointage est corrigé après coup.
 */
#[ORM\Entity(repositoryClass: ValidationSemaineRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_validation_semaine', fields: ['intervenant', 'lundi'])]
class ValidationSemaine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Intervenant $intervenant = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $lundi = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $salarieLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $adminLe = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $adminPar = null;

    /** Temps retenu pour la semaine, figé à la validation du responsable. */
    #[ORM\Column(options: ['default' => 0])]
    private int $minutesTravaillees = 0;

    /** Repos compensateur accordé pour cette semaine, compté à part des congés payés. */
    #[ORM\Column(options: ['default' => 0])]
    private int $minutesRepos = 0;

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

    public function getLundi(): ?\DateTimeImmutable
    {
        return $this->lundi;
    }

    public function setLundi(\DateTimeImmutable $lundi): static
    {
        $this->lundi = $lundi;

        return $this;
    }

    public function getSalarieLe(): ?\DateTimeImmutable
    {
        return $this->salarieLe;
    }

    public function setSalarieLe(?\DateTimeImmutable $salarieLe): static
    {
        $this->salarieLe = $salarieLe;

        return $this;
    }

    public function getAdminLe(): ?\DateTimeImmutable
    {
        return $this->adminLe;
    }

    public function setAdminLe(?\DateTimeImmutable $adminLe): static
    {
        $this->adminLe = $adminLe;

        return $this;
    }

    public function getAdminPar(): ?string
    {
        return $this->adminPar;
    }

    public function setAdminPar(?string $adminPar): static
    {
        $this->adminPar = $adminPar;

        return $this;
    }

    public function getMinutesTravaillees(): int
    {
        return $this->minutesTravaillees;
    }

    public function setMinutesTravaillees(int $minutes): static
    {
        $this->minutesTravaillees = $minutes;

        return $this;
    }

    public function getMinutesRepos(): int
    {
        return $this->minutesRepos;
    }

    public function setMinutesRepos(int $minutes): static
    {
        $this->minutesRepos = $minutes;

        return $this;
    }

    public function valideeParLeSalarie(): bool
    {
        return null !== $this->salarieLe;
    }

    public function valideeParLAdmin(): bool
    {
        return null !== $this->adminLe;
    }
}
