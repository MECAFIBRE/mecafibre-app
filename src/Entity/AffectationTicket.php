<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Une personne attribuée à un ticket, et le temps qu'elle y a passé. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_affectation_ticket', fields: ['ticket', 'intervenant'])]
class AffectationTicket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'affectations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Intervenant $intervenant;

    /** Temps passé, en minutes. Gardé quand la personne reprend, pour être complété. */
    #[ORM\Column(nullable: true)]
    private ?int $minutes = null;

    /** Vide tant que la personne n'a pas fini sa part. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finiLe = null;

    public function __construct(Ticket $ticket, Intervenant $intervenant)
    {
        $this->ticket = $ticket;
        $this->intervenant = $intervenant;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getIntervenant(): Intervenant
    {
        return $this->intervenant;
    }

    public function getMinutes(): ?int
    {
        return $this->minutes;
    }

    public function isFini(): bool
    {
        return null !== $this->finiLe;
    }

    public function finir(int $minutes, \DateTimeImmutable $le): void
    {
        $this->minutes = $minutes;
        $this->finiLe ??= $le;
    }

    public function reprendre(): void
    {
        $this->finiLe = null;
    }
}
