<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Réglage modifiable dans l'admin. */
#[ORM\Entity]
class Reglage
{
    #[ORM\Id]
    #[ORM\Column(length: 80)]
    private string $code;

    #[ORM\Column(length: 255)]
    private string $valeur;

    public function __construct(string $code, string $valeur)
    {
        $this->code = $code;
        $this->valeur = $valeur;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getValeur(): string
    {
        return $this->valeur;
    }

    public function setValeur(string $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }
}
