<?php

namespace App\Service;

/** Partie d'une intervention qui tient dans une même journée. */
final readonly class Segment
{
    public function __construct(
        public \DateTimeImmutable $debut,
        public \DateTimeImmutable $fin,
    ) {
    }

    public function chevauche(self $autre): bool
    {
        return $this->debut < $autre->fin && $autre->debut < $this->fin;
    }

    public function getMinutes(): int
    {
        return intdiv($this->fin->getTimestamp() - $this->debut->getTimestamp(), 60);
    }
}
