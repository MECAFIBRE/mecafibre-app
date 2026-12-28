<?php

namespace App\Command;

use App\Entity\Bateau;
use App\Repository\BateauRepository;
use App\Service\AnnoncesBateaux;
use App\Service\Galerie;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[AsCommand('app:demo:bateaux', 'Ajoute les trois annonces de la maquette, avec photos (développement seulement)')]
class ChargerDemoBateauxCommand
{
    private const BATEAUX = [
        ['Voilier quillard 9,50 m', 'Voilier', '2004', '9,50 m', 'In-bord diesel 27 ch, 1 150 h', 'Hendaye', 46000,
            "Quillard de croisière prêt à partir. Carré clair, cuisine équipée et moteur diesel facile d'accès.",
            "Moteur diesel révisé, joint de ligne d'arbre neuf\nCoque sondée, pas d'osmose relevée\nGréement dormant contrôlé",
            ["Tirant d'eau" => '1,60 m', 'Couchettes' => '6', 'Voiles' => 'Grand-voile 2019, génois sur enrouleur'], ['v-voilier', 'v-voilier2', 'v-voilier3']],
        ['Semi-rigide 6,50 m', 'Semi-rigide', '2019', '6,50 m', 'Hors-bord 150 ch, 260 h', 'Saint-Jean-de-Luz', 32500,
            'Semi-rigide sain et rapide, utilisé en balade côtière. Console centrale, bain de soleil avant et arceau. Remorque deux essieux incluse.',
            "Vidange moteur et embase\nPression et valves des flotteurs contrôlées\nBatterie neuve",
            ['Largeur' => '2,50 m', 'Flotteurs' => 'Hypalon', 'Catégorie' => 'B, 12 personnes'], ['v-rib', 'v-rib2', 'v-rib3']],
        ['Vedette pêche-promenade 8,10 m', 'Pêche-promenade', '2016', '8,10 m', 'Hors-bord 200 ch, 420 h', 'Hendaye', 54900,
            "Vedette de pêche côtière suivie par l'atelier depuis quatre saisons. Timonerie fermée, grand cockpit dégagé et passavants larges.",
            "Révision moteur des 400 heures\nTurbine, thermostat et anodes remplacés\nAntifouling refait",
            ['Largeur' => '2,85 m', 'Couchettes' => '2', 'Catégorie' => 'B, 8 personnes'], ['v-vedette']],
    ];

    public function __construct(
        private readonly BateauRepository $bateaux,
        private readonly AnnoncesBateaux $annonces,
        private readonly Galerie $galerie,
        #[Autowire('%kernel.project_dir%/donnees/demo')]
        private readonly string $photos,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->bateaux->count()) {
            $io->error("Il y a déjà des bateaux : rien n'a été ajouté.");

            return Command::FAILURE;
        }

        foreach (self::BATEAUX as [$nom, $type, $annee, $longueur, $moteur, $port, $prix, $description, $travaux, $caracteristiques, $photos]) {
            $bateau = (new Bateau())->setNom($nom)->setType($type)->setAnnee($annee)->setLongueur($longueur)->setMoteur($moteur)->setPort($port)->setPrix($prix)
                ->setDescription($description)->setTravaux($travaux)
                ->setCaracteristiques(array_map(static fn (string $cle, string $valeur) => ['cle' => $cle, 'valeur' => $valeur], array_keys($caracteristiques), $caracteristiques));
            $this->annonces->enregistrer($bateau);
            $this->annonces->ajouterPhotos($bateau, array_map(fn (string $photo) => $this->galerie->copier("$this->photos/$photo.jpg"), $photos));
        }

        $io->success('Trois annonces ajoutées.');

        return Command::SUCCESS;
    }
}
