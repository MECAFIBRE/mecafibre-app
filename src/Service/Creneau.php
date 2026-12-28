<?php

namespace App\Service;

use App\Entity\Intervenant;

final readonly class Creneau
{
    public function __construct(
        public Intervenant $intervenant,
        public \DateTimeImmutable $debut,
    ) {
    }
}
