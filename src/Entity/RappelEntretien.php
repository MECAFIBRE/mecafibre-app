<?php

namespace App\Entity;

use App\Repository\RappelEntretienRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Entretien à faire à une date, à un nombre d'heures moteur, ou au premier des deux. */
#[ORM\Entity(repositoryClass: RappelEntretienRepository::class)]
#[Assert\Expression('this.getEcheance() !== null or this.getHeures() !== null', message: 'Indiquez une date ou un nombre d\'heures moteur.')]
class RappelEntretien
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Navire $navire;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: "Indiquez l'entretien à faire.")]
    #[Assert\Length(max: 180)]
    private ?string $libelle = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 1000000, notInRangeMessage: 'Vérifiez les heures du moteur.')]
    private ?int $heures = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $faitLe = null;

    public function __construct(Navire $navire)
    {
        $this->navire = $navire;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNavire(): Navire
    {
        return $this->navire;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getEcheance(): ?\DateTimeImmutable
    {
        return $this->echeance;
    }

    public function setEcheance(?\DateTimeImmutable $echeance): static
    {
        $this->echeance = $echeance;

        return $this;
    }

    public function getHeures(): ?int
    {
        return $this->heures;
    }

    public function setHeures(?int $heures): static
    {
        $this->heures = $heures;

        return $this;
    }

    public function getFaitLe(): ?\DateTimeImmutable
    {
        return $this->faitLe;
    }

    public function setFaitLe(?\DateTimeImmutable $faitLe): static
    {
        $this->faitLe = $faitLe;

        return $this;
    }
}
