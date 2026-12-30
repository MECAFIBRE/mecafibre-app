<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Photo privée, rangée avec celles des navires. */
#[ORM\Entity]
class PhotoIntervention
{
    public const MOMENTS = ['avant' => 'Avant', 'apres' => 'Après'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'photos')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Intervention $intervention;

    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(length: 10)]
    private string $moment;

    public function __construct(Intervention $intervention, string $fichier, string $moment)
    {
        $this->intervention = $intervention;
        $this->fichier = $fichier;
        $this->moment = $moment;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIntervention(): Intervention
    {
        return $this->intervention;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getMoment(): string
    {
        return $this->moment;
    }
}
