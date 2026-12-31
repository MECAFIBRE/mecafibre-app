<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Service\Planning;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Validator\Constraints as Assert;

/** Saisie de l'encadré « Estimer et attribuer ». */
class Planification
{
    #[Assert\NotNull(message: 'Indiquez une durée.')]
    #[Assert\Range(min: 0.25, max: Planning::DUREE_MAX / 60, notInRangeMessage: 'La durée doit être comprise entre {{ min }} et {{ max }} heures.')]
    public ?float $heures = 2;

    #[Assert\NotNull(message: 'Indiquez une date et une heure.', groups: ['planifier'])]
    public ?\DateTimeImmutable $debut = null;

    /** @var Collection<int, Intervenant> */
    #[Assert\Count(min: 1, minMessage: 'Choisissez au moins une personne.', groups: ['planifier'])]
    public Collection $intervenants;

    /** Planifier même si quelqu'un est déjà pris. */
    public bool $forcer = false;

    /** @param list<Intervenant> $equipe */
    public function __construct(array $equipe = [])
    {
        $this->intervenants = new ArrayCollection($equipe);
    }

    public function getMinutes(): int
    {
        return (int) round((float) $this->heures * 60);
    }
}
