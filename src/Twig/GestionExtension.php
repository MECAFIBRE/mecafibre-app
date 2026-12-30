<?php

namespace App\Twig;

use App\Entity\Demande;
use App\Entity\Ticket;
use App\Repository\DemandeRepository;
use App\Repository\TicketRepository;
use App\Service\Format;
use App\Service\GestionTickets;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

class GestionExtension
{
    public function __construct(
        private readonly Format $format,
        private readonly TicketRepository $tickets,
        private readonly GestionTickets $gestion,
        private readonly DemandeRepository $demandes,
    ) {
    }

    #[AsTwigFilter('duree')]
    public function duree(?int $minutes): string
    {
        return $this->format->duree($minutes);
    }

    #[AsTwigFilter('heures')]
    public function heures(?int $minutes): string
    {
        return $this->format->heures($minutes);
    }

    #[AsTwigFilter('mois')]
    public function mois(\DateTimeInterface $date): string
    {
        return $this->format->mois($date);
    }

    #[AsTwigFilter('jour')]
    public function jour(\DateTimeInterface $date): string
    {
        return $this->format->jour($date);
    }

    #[AsTwigFilter('date_longue')]
    public function dateLongue(\DateTimeInterface $date): string
    {
        return $this->format->date($date);
    }

    #[AsTwigFilter('heure')]
    public function heure(\DateTimeInterface $date): string
    {
        return $this->format->heure($date);
    }

    #[AsTwigFilter('depuis')]
    public function depuis(\DateTimeInterface $date): string
    {
        return $this->format->depuis($date);
    }

    #[AsTwigFunction('nombre_nouveaux_tickets')]
    public function nombreNouveauxTickets(): int
    {
        return $this->tickets->count(['statut' => Ticket::STATUT_NOUVEAU, 'spam' => false]);
    }

    #[AsTwigFunction('nombre_nouvelles_demandes')]
    public function nombreNouvellesDemandes(): int
    {
        return $this->demandes->count(['statut' => Demande::STATUT_NOUVELLE]);
    }

    #[AsTwigFunction('peut')]
    public function peut(Ticket $ticket, string $transition): bool
    {
        return $this->gestion->peut($ticket, $transition);
    }
}
