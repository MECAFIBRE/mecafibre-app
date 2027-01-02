<?php

namespace App\Twig;

use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\Ticket;
use App\Repository\InterventionRepository;
use App\Repository\NavireRepository;
use App\Repository\RappelEntretienRepository;
use App\Repository\TicketRepository;
use App\Service\Rapprochements;
use Twig\Attribute\AsTwigFunction;

class NavireExtension
{
    public function __construct(
        private readonly NavireRepository $navires,
        private readonly TicketRepository $tickets,
        private readonly Rapprochements $rapprochements,
        private readonly InterventionRepository $interventions,
        private readonly RappelEntretienRepository $rappels,
    ) {
    }

    /** Fiches à vérifier, tickets dont le navire reste à choisir, interventions à valider, entretiens à faire. */
    #[AsTwigFunction('nombre_navires_a_traiter')]
    public function nombreATraiter(): int
    {
        return $this->navires->count(['aVerifier' => true]) + $this->tickets->count(['navireAChoisir' => true, 'spam' => false])
            + $this->tickets->nombreInterventionsAValider()
            + \count($this->rappels->dus());
    }

    #[AsTwigFunction('intervention_du_ticket')]
    public function intervention(Ticket $ticket): ?Intervention
    {
        return $this->interventions->findOneBy(['ticket' => $ticket]);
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

    /** @return list<array{code: string, libelle: string, ticket: string, fiche: string, modifiable: bool}> */
    #[AsTwigFunction('differences_navire')]
    public function differences(Ticket $ticket): array
    {
        return $this->rapprochements->differences($ticket);
    }
}
