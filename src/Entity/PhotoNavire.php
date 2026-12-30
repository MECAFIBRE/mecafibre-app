<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Photo gardée hors de public/ : elle n'est servie qu'aux administrateurs. */
#[ORM\Entity]
class PhotoNavire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column]
    private int $position;

    #[ORM\ManyToOne(inversedBy: 'photos')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Navire $navire;

    public function __construct(Navire $navire, string $fichier, int $position)
    {
        $this->navire = $navire;
        $this->fichier = $fichier;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getNavire(): Navire
    {
        return $this->navire;
    }
}
