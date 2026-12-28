<?php

namespace App\Command;

use App\Entity\Bateau;
use App\Repository\BateauRepository;
use App\Service\AnnoncesBateaux;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[AsCommand('app:demo:bateaux', 'Ajoute les trois annonces de la page actuelle du site, sans photo (développement seulement)')]
class ChargerDemoBateauxCommand
{
    public function __construct(private readonly BateauRepository $bateaux, private readonly AnnoncesBateaux $annonces)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->bateaux->count()) {
            $io->error("Il y a déjà des bateaux : rien n'a été ajouté.");

            return Command::FAILURE;
        }

        foreach ([
            ['Voilier quillard 9,50 m', 'Voilier', '2004', '9,50 m', 'In-bord diesel 27 ch, 1 150 h', 'Hendaye', 46000],
            ['Semi-rigide 6,50 m', 'Semi-rigide', '2019', '6,50 m', 'Hors-bord 150 ch, 260 h', 'Saint-Jean-de-Luz', 32500],
            ['Vedette pêche-promenade 8,10 m', 'Pêche-promenade', '2016', '8,10 m', 'Hors-bord 200 ch, 420 h', 'Hendaye', 54900],
        ] as [$nom, $type, $annee, $longueur, $moteur, $port, $prix]) {
            $this->annonces->enregistrer((new Bateau())->setNom($nom)->setType($type)->setAnnee($annee)->setLongueur($longueur)->setMoteur($moteur)->setPort($port)->setPrix($prix));
        }

        $io->success('Trois annonces ajoutées.');

        return Command::SUCCESS;
    }
}
