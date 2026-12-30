<?php

namespace App\Twig;

use App\Entity\Navire;
use App\Entity\Ticket;
use App\Repository\NavireRepository;
use App\Repository\TicketRepository;
use App\Service\Rapprochements;
use Twig\Attribute\AsTwigFunction;

class NavireExtension
{
    public function __construct(
        private readonly NavireRepository $navires,
        private readonly TicketRepository $tickets,
        private readonly Rapprochements $rapprochements,
    ) {
    }

    /** Fiches à vérifier et tickets dont le navire reste à choisir. */
    #[AsTwigFunction('nombre_navires_a_traiter')]
    public function nombreATraiter(): int
    {
        return $this->navires->count(['aVerifier' => true]) + $this->tickets->count(['navireAChoisir' => true, 'spam' => false]);
    }

    /** @return list<Navire> */
    #[AsTwigFunction('navires_possibles')]
    public function possibles(Ticket $ticket): array
    {
        return $this->rapprochements->candidats($ticket);
    }

    /** @return list<Navire> */
    #[AsTwigFunction('tous_les_navires')]
    public function tous(): array
    {
        return $this->navires->findBy([], ['nomCompare' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<array{libelle: string, ticket: string, fiche: string}> */
    #[AsTwigFunction('differences_navire')]
    public function differences(Ticket $ticket): array
    {
        return $this->rapprochements->differences($ticket);
    }
}
