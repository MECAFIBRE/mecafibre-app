<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Lien daté entre un navire et son propriétaire. Une date de fin marque un ancien propriétaire. */
#[ORM\Entity]
class ProprieteNavire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'proprietes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Navire $navire;

    #[ORM\ManyToOne(inversedBy: 'proprietes')]
    #[ORM\JoinColumn(nullable: false)]
    private Proprietaire $proprietaire;

    /** Vide quand la date d'achat n'est pas connue. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $depuis = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $jusqua = null;

    public function __construct(Navire $navire, Proprietaire $proprietaire, ?\DateTimeImmutable $depuis = null)
    {
        $this->navire = $navire;
        $this->proprietaire = $proprietaire;
        $this->depuis = $depuis;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNavire(): Navire
    {
        return $this->navire;
    }

    public function getProprietaire(): Proprietaire
    {
        return $this->proprietaire;
    }

    public function getDepuis(): ?\DateTimeImmutable
    {
        return $this->depuis;
    }

    public function getJusqua(): ?\DateTimeImmutable
    {
        return $this->jusqua;
    }

    public function terminer(\DateTimeImmutable $jusqua): static
    {
        $this->jusqua = $jusqua;

        return $this;
    }

    public function estActuelle(): bool
    {
        return null === $this->jusqua;
    }
}
