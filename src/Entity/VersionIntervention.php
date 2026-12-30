<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Contenu d'une intervention avant une correction, avec son auteur et sa date. */
#[ORM\Entity]
class VersionIntervention
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'versions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Intervention $intervention;

    /** @var array<string, string> Valeur affichée de chaque champ, par libellé */
    #[ORM\Column(type: Types::JSON)]
    private array $contenu;

    #[ORM\Column(length: 120)]
    private string $auteur;

    #[ORM\Column]
    private \DateTimeImmutable $enregistreeLe;

    /** @param array<string, string> $contenu */
    public function __construct(Intervention $intervention, array $contenu)
    {
        $this->intervention = $intervention;
        $this->contenu = $contenu;
        $this->auteur = $intervention->getAuteur();
        $this->enregistreeLe = $intervention->getEnregistreeLe();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIntervention(): Intervention
    {
        return $this->intervention;
    }

    /** @return array<string, string> */
    public function getContenu(): array
    {
        return $this->contenu;
    }

    public function getAuteur(): string
    {
        return $this->auteur;
    }

    public function getEnregistreeLe(): \DateTimeImmutable
    {
        return $this->enregistreeLe;
    }
}
