<?php

namespace App\Security;

use App\Entity\Intervenant;

/** Le salarié doit taper son code avant d'aller plus loin. */
class CodeAttenduException extends \RuntimeException
{
    public function __construct(public readonly Intervenant $intervenant)
    {
        parent::__construct('Code personnel attendu.');
    }
}
