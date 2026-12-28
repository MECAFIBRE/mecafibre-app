<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Photo jointe par un client à une demande d'intervention ou à une demande de contact. */
#[ORM\Entity]
class PhotoClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\ManyToOne(inversedBy: 'photos')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Ticket $ticket = null;

    #[ORM\ManyToOne(inversedBy: 'photos')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Demande $demande = null;

    public function __construct(string $fichier, Ticket|Demande $origine)
    {
        $this->fichier = $fichier;

        if ($origine instanceof Ticket) {
            $this->ticket = $origine;
        } else {
            $this->demande = $origine;
        }

        $origine->getPhotos()->add($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    public function getDemande(): ?Demande
    {
        return $this->demande;
    }
}
