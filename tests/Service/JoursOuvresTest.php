<?php

namespace App\Tests\Service;

use App\Service\JoursOuvres;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JoursOuvresTest extends TestCase
{
    #[DataProvider('jours')]
    public function testEstOuvre(string $jour, bool $ouvre): void
    {
        $this->assertSame($ouvre, (new JoursOuvres())->estOuvre(new \DateTimeImmutable($jour)));
    }

    public static function jours(): iterable
    {
        yield 'lundi ordinaire' => ['2026-12-28', true];
        yield 'jour de l\'an' => ['2027-01-01', false];
        yield 'samedi' => ['2027-01-02', false];
        yield 'lundi de Pâques' => ['2027-03-29', false];
        yield 'Ascension' => ['2027-05-06', false];
        yield 'lundi de Pentecôte' => ['2027-05-17', false];
        yield 'lendemain de Pentecôte' => ['2027-05-18', true];
    }
}
