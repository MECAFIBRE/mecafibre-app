<?php

namespace App\Service;

use App\Entity\Intervenant;

final readonly class Creneau
{
    /** @param list<Intervenant> $equipe */
    public function __construct(
        public array $equipe,
        public \DateTimeImmutable $debut,
    ) {
    }
}
