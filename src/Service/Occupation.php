<?php

namespace App\Service;

use App\Entity\Ticket;

/** Un ticket et la partie de journée qu'il occupe. */
final readonly class Occupation
{
    public function __construct(
        public Ticket $ticket,
        public Segment $segment,
    ) {
    }
}
