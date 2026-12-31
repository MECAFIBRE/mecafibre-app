<?php

namespace App\Form;

use Symfony\Component\Validator\Constraints as Assert;

/** Règles des congés, modifiables dans l'admin. Les nombres de jours sont en jours ouvrables, comme dans la loi. */
class ReglesConges
{
    public const OUVRABLES = 'ouvrables';
    public const OUVRES = 'ouvres';

    #[Assert\Choice(choices: [self::OUVRABLES, self::OUVRES])]
    public string $unite = self::OUVRABLES;

    #[Assert\NotNull, Assert\Range(min: 0, max: 5)]
    public ?float $parMois = 2.5;

    #[Assert\NotNull, Assert\Range(min: 0, max: 60)]
    public ?float $maximum = 30;

    #[Assert\NotNull, Assert\Range(min: 0, max: 5)]
    public ?float $parMoisMaladie = 2;

    #[Assert\NotNull, Assert\Range(min: 0, max: 60)]
    public ?float $maximumMaladie = 24;

    /** Mois où commence la période : juin, donc du 1er juin au 31 mai. */
    #[Assert\NotNull, Assert\Range(min: 1, max: 12)]
    public ?int $moisDebut = 6;

    #[Assert\NotNull, Assert\Range(min: 0, max: 11)]
    public ?int $moisRappel = 3;

    public function enOuvres(): bool
    {
        return self::OUVRES === $this->unite;
    }

    public function uniteLibelle(): string
    {
        return $this->enOuvres() ? 'jours ouvrés' : 'jours ouvrables';
    }
}
