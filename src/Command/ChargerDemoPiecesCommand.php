<?php

namespace App\Command;

use App\Entity\Piece;
use App\Repository\PieceRepository;
use App\Service\CataloguePieces;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[AsCommand('app:demo:pieces', 'Ajoute les douze pièces de la page actuelle du site, sans photo (développement seulement)')]
class ChargerDemoPiecesCommand
{
    private const PIECES = [
        ['Hélice aluminium 14 x 19 pouces', 'HEL-14x19-AL', 'Hélices et embases', 'Neuf', 289, 'Hors-bord 115 à 150 ch, moyeu 15 cannelures'],
        ['Hélice inox 15 x 17 pouces', 'HEL-15x17-INOX', 'Hélices et embases', 'Occasion', 420, 'Hors-bord 150 à 250 ch, pales rééquilibrées'],
        ['Kit turbine de pompe à eau', 'TUR-KIT-90', 'Moteur hors-bord', 'Neuf', 68, 'Hors-bord 75 à 90 ch, joints et goupille'],
        ['Embase complète, rapport 1,86', 'EMB-STD-200', 'Hélices et embases', 'Occasion', 1850, 'Hors-bord 200 ch de 2015, pignons contrôlés'],
        ['Alternateur 12 V, 70 A', 'ALT-12V-70', 'Moteur in-bord', 'Neuf', 245, 'In-bord diesel 20 à 40 ch, poulie simple'],
        ['Sonde tableau arrière 83/200 kHz', 'SON-TRD-83', 'Électronique', 'Neuf', 129, 'Connecteur 7 broches, câble de 6 m'],
        ['Vérin de pilote automatique', 'PIL-VER-HYD', 'Hydraulique', 'Occasion', 690, "Bateaux jusqu'à 12 m, testé au banc"],
        ['Flexible haute pression sur mesure', 'FLE-HP-1M', 'Hydraulique', 'Neuf', 42, 'Embouts métriques ou JIC, prix au mètre'],
        ['Pompe de direction assistée', 'DIR-POMPE-350', 'Hydraulique', 'Occasion', 380, 'Vedettes de 8 à 11 m, joints refaits'],
        ["Jeu d'anodes zinc", 'ANO-KIT-ZN', 'Consommables', 'Neuf', 54, 'Kit selon la marque du moteur'],
        ['Batterie AGM 12 V, 100 Ah', 'BAT-AGM-100', 'Électronique', 'Neuf', 275, 'Servitude ou démarrage'],
        ['Gelcoat blanc de finition, 1 kg', 'GEL-BLANC-1K', 'Consommables', 'Neuf', 39, 'Catalyseur vendu à part'],
    ];

    public function __construct(private readonly PieceRepository $pieces, private readonly CataloguePieces $catalogue)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->pieces->count()) {
            $io->error("Il y a déjà des pièces : rien n'a été ajouté.");

            return Command::FAILURE;
        }

        foreach (self::PIECES as [$nom, $reference, $categorie, $etat, $prix, $description]) {
            $this->catalogue->enregistrer((new Piece())->setNom($nom)->setReference($reference)->setCategorie($categorie)->setEtat($etat)->setPrix($prix)->setDescription($description));
        }

        $io->success('Douze pièces ajoutées.');

        return Command::SUCCESS;
    }
}
