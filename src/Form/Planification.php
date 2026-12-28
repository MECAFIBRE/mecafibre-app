<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Service\Planning;
use Symfony\Component\Validator\Constraints as Assert;

/** Saisie de l'encadré « Estimer et attribuer ». */
class Planification
{
    #[Assert\NotNull(message: 'Indiquez une durée.')]
    #[Assert\Range(min: 0.25, max: Planning::DUREE_MAX / 60, notInRangeMessage: 'La durée doit être comprise entre {{ min }} et {{ max }} heures.')]
    public ?float $heures = 2;

    #[Assert\NotNull(message: 'Indiquez une date et une heure.', groups: ['planifier'])]
    public ?\DateTimeImmutable $debut = null;

    #[Assert\NotNull(message: 'Choisissez un intervenant.', groups: ['planifier'])]
    public ?Intervenant $intervenant = null;

    /** Planifier même si l'intervenant est déjà pris. */
    public bool $forcer = false;

    public function getMinutes(): int
    {
        return (int) round((float) $this->heures * 60);
    }
}
