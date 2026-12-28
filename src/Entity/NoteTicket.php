<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class NoteTicket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'notes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    #[ORM\Column(length: 120)]
    private string $auteur;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(Ticket $ticket, string $texte, string $auteur, \DateTimeImmutable $creeLe)
    {
        $this->ticket = $ticket;
        $this->texte = $texte;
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

    public function getTexte(): string
    {
        return $this->texte;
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
