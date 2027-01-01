<?php

namespace App\Service;

use App\Entity\Manutention;

/** Une mise à terre ou une mise à flot, à placer dans un calendrier. */
final readonly class Mouvement
{
    public function __construct(
        public Manutention $manutention,
        public string $type,
        public \DateTimeImmutable $le,
    ) {
    }

    public function getLibelle(): string
    {
        return Manutention::MOUVEMENTS[$this->type];
    }
}
