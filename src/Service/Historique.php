<?php

namespace App\Service;

use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\Ticket;
use App\Repository\InterventionRepository;
use App\Repository\TicketRepository;

/** Une seule chronologie par navire : ses interventions, et les tickets qui n'en ont pas donné. */
class Historique
{
    public function __construct(private readonly InterventionRepository $interventions, private readonly TicketRepository $tickets)
    {
    }

    /** @return list<array{date: \DateTimeImmutable, type: string, intervention: ?Intervention, ticket: ?Ticket}> Du plus récent au plus ancien */
    public function pourNavire(Navire $navire): array
    {
        $lignes = $dejaValides = [];

        foreach ($this->interventions->pourNavire($navire) as $intervention) {
            $dejaValides[] = $intervention->getTicket()?->getId();
            $lignes[] = ['date' => $intervention->getJour(), 'type' => (string) $intervention->getType(), 'intervention' => $intervention, 'ticket' => $intervention->getTicket()];
        }

        foreach ($this->tickets->pourNavire($navire) as $ticket) {
            if (!\in_array($ticket->getId(), $dejaValides, true)) {
                $lignes[] = ['date' => $ticket->getTermineLe() ?? $ticket->getRecuLe(), 'type' => (string) $ticket->getType(), 'intervention' => null, 'ticket' => $ticket];
            }
        }

        usort($lignes, static fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $lignes;
    }

    /**
     * @param list<array{date: \DateTimeImmutable, type: string}> $lignes
     *
     * @return list<array<string, mixed>>
     */
    public static function filtrer(array $lignes, string $type, string $annee): array
    {
        return array_values(array_filter($lignes, static fn (array $ligne) => ('' === $type || $type === $ligne['type']) && ('' === $annee || $annee === $ligne['date']->format('Y'))));
    }
}
