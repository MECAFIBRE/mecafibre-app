<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class MoteurNavire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'moteurs')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Navire $navire = null;

    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $marque = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $modele = null;

    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $numeroSerie = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1900, max: 2100, notInRangeMessage: "Vérifiez l'année du moteur.")]
    private ?int $annee = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 1000000, notInRangeMessage: 'Vérifiez les heures du moteur.')]
    private ?int $heures = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function estVide(): bool
    {
        return null === ($this->marque ?? $this->modele ?? $this->numeroSerie ?? $this->annee ?? $this->heures);
    }

    public function getNavire(): ?Navire
    {
        return $this->navire;
    }

    public function setNavire(?Navire $navire): static
    {
        $this->navire = $navire;

        return $this;
    }

    public function getMarque(): ?string
    {
        return $this->marque;
    }

    public function setMarque(?string $marque): static
    {
        $this->marque = $marque;

        return $this;
    }

    public function getModele(): ?string
    {
        return $this->modele;
    }

    public function setModele(?string $modele): static
    {
        $this->modele = $modele;

        return $this;
    }

    public function getNumeroSerie(): ?string
    {
        return $this->numeroSerie;
    }

    public function setNumeroSerie(?string $numeroSerie): static
    {
        $this->numeroSerie = $numeroSerie;

        return $this;
    }

    public function getAnnee(): ?int
    {
        return $this->annee;
    }

    public function setAnnee(?int $annee): static
    {
        $this->annee = $annee;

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
}
