<?php

namespace App\Tests\Service;

use App\Service\Normalisation;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class NormalisationTest extends TestCase
{
    #[TestWith(['ST C30893', 'st-c30893'])]
    #[TestWith(['L\'Étoile de Mer', 'letoile  DE-mer'])]
    public function testLesEcrituresDUnMemeTexteSeRejoignent(string $a, string $b): void
    {
        $this->assertSame(Normalisation::texte($a), Normalisation::texte($b));
    }

    #[TestWith(['+33 6 39 98 00 01', '0639980001'])]
    #[TestWith(['0033 (0)6.39.98.00.01', '0639980001'])]
    #[TestWith(['06 39 98 00 01', '0639980001'])]
    #[TestWith(['+34 600 00 00 00', '34600000000'])]
    #[TestWith([null, ''])]
    public function testLesTelephonesSeComparent(?string $saisie, string $attendu): void
    {
        $this->assertSame($attendu, Normalisation::telephone($saisie));
    }
}
