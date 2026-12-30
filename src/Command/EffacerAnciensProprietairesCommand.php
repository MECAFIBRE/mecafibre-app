<?php

namespace App\Command;

use App\Service\AnciensProprietaires;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Lancée chaque nuit par la tâche que pose deploiement/installer.sh. */
#[AsCommand('app:proprietaires:effacer-anciens', 'Efface les coordonnées des anciens propriétaires après le délai réglé dans l\'admin')]
class EffacerAnciensProprietairesCommand
{
    public function __construct(private readonly AnciensProprietaires $anciens)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(\sprintf('Coordonnées effacées : %d', $this->anciens->effacer()));

        return Command::SUCCESS;
    }
}
