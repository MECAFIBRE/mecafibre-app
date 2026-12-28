<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class EvenementTicket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'evenements')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\Column(length: 255)]
    private string $libelle;

    #[ORM\Column(length: 120)]
    private string $auteur;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(Ticket $ticket, string $libelle, string $auteur, \DateTimeImmutable $creeLe)
    {
        $this->ticket = $ticket;
        $this->libelle = mb_substr($libelle, 0, 255);
        $this->auteur = $auteur;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getAuteur(): string
    {
        return $this->auteur;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
