<?php

namespace App\Service;

use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as OptionsCsv;
use OpenSpout\Reader\CSV\Reader as LecteurCsv;
use OpenSpout\Reader\XLSX\Reader as LecteurXlsx;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Reprend un fichier de clients. Une fiche déjà enregistrée n'est jamais modifiée. */
class ImportClients
{
    public const LIGNES_MAX = 500;

    public const COLONNES = [
        'bateau' => 'Nom du bateau', 'immatriculation' => 'Immatriculation', 'type' => 'Type', 'constructeur' => 'Constructeur', 'modele' => 'Modèle', 'annee' => 'Année',
        'longueur' => 'Longueur', 'moteur' => 'Moteur', 'heuresMoteur' => 'Heures moteur', 'port' => 'Port', 'ponton' => 'Ponton', 'place' => 'Place',
        'proprietaire' => 'Propriétaire', 'telephone' => 'Téléphone', 'email' => 'Email', 'adresse' => 'Adresse', 'notes' => 'Notes',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NavireRepository $navires,
        private readonly ProprietaireRepository $proprietaires,
        private readonly Navires $gestion,
        private readonly ValidatorInterface $validateur,
    ) {
    }

    /**
     * @return list<array<string, string>>
     *
     * @throws \DomainException Quand le fichier ne convient pas. Le message est destiné à l'admin
     */
    public function lire(string $chemin, string $extension): array
    {
        try {
            $brutes = $this->lignesBrutes($chemin, $extension);
        } catch (\Throwable) {
            throw new \DomainException("Ce fichier ne s'ouvre pas. Enregistrez-le au format Excel (.xlsx) ou CSV.");
        }

        $cles = [];

        foreach (array_shift($brutes) ?? [] as $rang => $titre) {
            $cle = array_find_key(self::COLONNES, static fn (string $libelle) => Normalisation::texte($libelle) === Normalisation::texte($titre));

            if (null !== $cle) {
                $cles[$rang] = $cle;
            }
        }

        if (array_diff(['bateau', 'proprietaire'], $cles)) {
            throw new \DomainException('La première ligne doit contenir au moins les titres « Nom du bateau » et « Propriétaire », comme dans le modèle.');
        }

        $lignes = [];

        foreach ($brutes as $brute) {
            $ligne = array_fill_keys(array_keys(self::COLONNES), '');

            foreach ($cles as $rang => $cle) {
                $ligne[$cle] = $brute[$rang] ?? '';
            }

            // Excel retire le zéro des numéros de téléphone saisis comme des nombres
            $ligne['telephone'] = preg_replace('/^(?=[1-9]\d{8}$)/', '0', $ligne['telephone']) ?? '';

            if ('' !== implode('', $ligne)) {
                $lignes[] = $ligne;
            }
        }

        if ([] === $lignes) {
            throw new \DomainException('Ce fichier ne contient aucun client.');
        }

        if (\count($lignes) > self::LIGNES_MAX) {
            throw new \DomainException(\sprintf('Ce fichier a plus de %d lignes. Coupez-le en plusieurs fichiers.', self::LIGNES_MAX));
        }

        return $lignes;
    }

    /**
     * @param list<array<string, string>> $lignes
     *
     * @return list<array{ligne: array<string, string>, etat: 'nouveau'|'doute'|'connu'|'erreur', message: string}>
     */
    public function analyser(array $lignes): array
    {
        $resultat = [];

        foreach ($lignes as $i => $ligne) {
            [$etat, $message] = $this->examiner($ligne, \array_slice($lignes, 0, $i));
            $resultat[] = ['ligne' => $ligne, 'etat' => $etat, 'message' => $message];
        }

        return $resultat;
    }

    /**
     * @param list<array<string, string>> $lignes Lignes choisies par l'admin
     *
     * @return array{navires: int, clients: int} Navires ajoutés, et clients ajoutés sans navire
     */
    public function importer(array $lignes, string $auteur): array
    {
        return $this->em->wrapInTransaction(function () use ($lignes, $auteur): array {
            $nombres = ['navires' => 0, 'clients' => 0];

            foreach ($lignes as $ligne) {
                [$navire, $proprietaire] = $this->construire($ligne);

                if ('' !== $this->erreur($ligne, $navire, $proprietaire)) {
                    continue;
                }

                if (self::sansNavire($ligne)) {
                    // Coché malgré un doute, le client est ajouté ; déjà connu sous ce nom, il ne l'est pas deux fois
                    if ('connu' !== $this->examinerClient($ligne, $proprietaire, [])[0]) {
                        $this->em->persist($proprietaire->setNotes('' === $ligne['notes'] ? null : $ligne['notes']));
                        $this->em->flush();
                        ++$nombres['clients'];
                    }

                    continue;
                }

                $this->gestion->creer($navire, $this->proprietaireConnu($ligne) ?? $proprietaire, $auteur);
                ++$nombres['navires'];
            }

            return $nombres;
        });
    }

    /** Écrit le modèle à remplir. Les explications sont dans une deuxième feuille, qui n'est pas lue. */
    public function ecrireModele(string $chemin): void
    {
        $gras = new Style(fontBold: true);
        $ecrivain = new Writer();
        $ecrivain->openToFile($chemin);
        $feuille = $ecrivain->getCurrentSheet()->setName('Clients');
        $feuille->setColumnWidthForRange(20, 1, \count(self::COLONNES));
        $ecrivain->addRow(Row::fromValuesWithStyle(array_values(self::COLONNES), $gras));

        $aide = $ecrivain->addNewSheetAndMakeItCurrent()->setName('Explications');
        $aide->setColumnWidthForRange(28, 1, 1);
        $aide->setColumnWidthForRange(90, 2, 2);

        foreach ([
            ['Remplir la feuille « Clients »', 'Une ligne par bateau. Ne changez pas les titres de la première ligne.'],
            ['Obligatoire', 'Le propriétaire. Laissez vide ce que vous ne savez pas.'],
            ['Client sans bateau', 'Laissez vides toutes les colonnes du bateau : seul le client est ajouté.'],
            ['Plusieurs bateaux', 'Répétez le propriétaire, son téléphone et son email sur chaque ligne.'],
            ['Type', implode(', ', Navire::TYPES)],
            ['Année et heures moteur', 'Seulement des chiffres.'],
            ['À ne pas mettre', "Code d'accès, pièce d'identité ou coordonnées bancaires."],
            ['Exemple de ligne', 'Mouette ; ST C00000 ; Voilier ; Beneteau ; First 30 ; 1985 ; 9,10 m ; Volvo MD7 ; 1200 ; Hendaye ; I ; 49 ; Alix Fictif ; 06 39 98 00 01 ; alix@example.com'],
        ] as $texte) {
            $ecrivain->addRow(Row::fromValues($texte));
        }

        $ecrivain->setCurrentSheet($feuille);
        $ecrivain->close();
    }

    /** @return list<array<int, string>> */
    private function lignesBrutes(string $chemin, string $extension): array
    {
        if ('csv' === $extension) {
            $debut = (string) file_get_contents($chemin);
            $titres = strtok($debut, "\r\n") ?: '';
            $lecteur = new LecteurCsv(new OptionsCsv(
                FIELD_DELIMITER: array_find([';', "\t"], static fn (string $s) => substr_count($titres, $s) > substr_count($titres, ',')) ?? ',',
                // Excel enregistre encore certains CSV dans l'ancien codage de Windows
                ENCODING: mb_check_encoding($debut, 'UTF-8') ? 'UTF-8' : 'Windows-1252',
            ));
        } else {
            $lecteur = new LecteurXlsx();
        }

        $lignes = [];
        $lecteur->open($chemin);

        foreach ($lecteur->getSheetIterator() as $feuille) {
            foreach ($feuille->getRowIterator() as $ligne) {
                // Les clés sont les numéros de colonne : une cellule vide peut manquer
                $lignes[] = array_map(self::texte(...), $ligne->toArray());

                // Une ligne de titres, et une de trop pour signaler le dépassement
                if (\count($lignes) > self::LIGNES_MAX + 1) {
                    break;
                }
            }

            break;
        }

        $lecteur->close();

        return $lignes;
    }

    private static function texte(mixed $valeur): string
    {
        $texte = match (true) {
            $valeur instanceof \DateTimeInterface => $valeur->format('d/m/Y'),
            \is_float($valeur) => str_replace('.', ',', (string) $valeur),
            \is_scalar($valeur) => (string) $valeur,
            default => '',
        };

        // L'apostrophe de protection est ajoutée par l'export CSV
        return trim((string) preg_replace("/^'(?=[=+\-@])/", '', $texte), " \n\r\t\v\0\u{A0}\u{FEFF}");
    }

    /**
     * @param array<string, string>       $ligne
     * @param list<array<string, string>> $precedentes
     *
     * @return array{0: 'nouveau'|'doute'|'connu'|'erreur', 1: string}
     */
    private function examiner(array $ligne, array $precedentes): array
    {
        [$navire, $proprietaire] = $this->construire($ligne);

        if ('' !== $erreur = $this->erreur($ligne, $navire, $proprietaire)) {
            return ['erreur', $erreur];
        }

        if (self::sansNavire($ligne)) {
            return $this->examinerClient($ligne, $proprietaire, $precedentes);
        }

        $candidats = $this->navires->ressemblants($ligne['bateau'], $ligne['immatriculation']);
        $connu = array_find($candidats, static fn (Navire $n) => ('' !== $navire->getImmatriculationComparee() && $navire->getImmatriculationComparee() === $n->getImmatriculationComparee())
            || ($navire->getNomCompare() === $n->getNomCompare() && array_any($n->getProprietaires(), static fn (Proprietaire $p) => $p->getNomCompare() === $proprietaire->getNomCompare())));

        if (null !== $connu) {
            return ['connu', \sprintf('Déjà enregistré : %s.', self::presenter($connu))];
        }

        if ([] !== $candidats) {
            return ['doute', \sprintf('Ressemble à %s.', implode(' et ', array_map(self::presenter(...), $candidats)))];
        }

        foreach ($precedentes as $rang => $autre) {
            if (Normalisation::nomsProches($navire->getNomCompare(), Normalisation::texte($autre['bateau']))
                || ('' !== $navire->getImmatriculationComparee() && $navire->getImmatriculationComparee() === Normalisation::texte($autre['immatriculation']))) {
                // La première ligne du fichier contient les titres
                return ['doute', \sprintf('Ressemble à la ligne %d du fichier, « %s ».', $rang + 2, $autre['bateau'])];
            }
        }

        $existant = $this->proprietaireConnu($ligne);

        return null !== $existant && $existant->getNomCompare() !== $proprietaire->getNomCompare()
            ? ['doute', \sprintf('Ces coordonnées sont déjà celles de %s : le navire lui sera attribué.', $existant->getNom())]
            : ['nouveau', null === $existant ? '' : 'Propriétaire déjà enregistré.'];
    }

    /** @param array<string, string> $ligne */
    private static function sansNavire(array $ligne): bool
    {
        return '' === implode('', array_diff_key($ligne, array_flip(['proprietaire', 'telephone', 'email', 'adresse', 'notes'])));
    }

    /**
     * @param array<string, string>       $ligne
     * @param list<array<string, string>> $precedentes
     *
     * @return array{0: 'nouveau'|'doute'|'connu', 1: string}
     */
    private function examinerClient(array $ligne, Proprietaire $proprietaire, array $precedentes): array
    {
        $memes = $this->proprietaires->memesCoordonnees($ligne['telephone'], $ligne['email']);
        $homonymes = $this->proprietaires->findBy(['nomCompare' => $proprietaire->getNomCompare()]);

        if (array_any($homonymes, static fn (Proprietaire $p) => '' === $ligne['telephone'].$ligne['email'] || \in_array($p, $memes, true))) {
            return ['connu', 'Client déjà enregistré.'];
        }

        if ([] !== $homonymes) {
            return ['doute', 'Un client du même nom est enregistré, avec d\'autres coordonnées.'];
        }

        if ([] !== $memes) {
            return ['doute', \sprintf('Ces coordonnées sont déjà celles de %s.', $memes[0]->getNom())];
        }

        $telephone = Normalisation::telephone($ligne['telephone']);
        $email = Normalisation::email($ligne['email']);

        foreach ($precedentes as $rang => $autre) {
            if ($proprietaire->getNomCompare() === Normalisation::texte($autre['proprietaire'])
                || ('' !== $telephone && $telephone === Normalisation::telephone($autre['telephone']))
                || ('' !== $email && $email === Normalisation::email($autre['email']))) {
                return ['doute', \sprintf('Même nom ou mêmes coordonnées que la ligne %d du fichier, « %s ».', $rang + 2, $autre['proprietaire'])];
            }
        }

        return ['nouveau', 'Client sans bateau.'];
    }

    /**
     * @param array<string, string> $ligne
     *
     * @return array{0: Navire, 1: Proprietaire}
     */
    private function construire(array $ligne): array
    {
        $vide = static fn (string $cle) => '' === $ligne[$cle] ? null : $ligne[$cle];
        $type = array_find_key(Navire::TYPES, static fn (string $libelle) => Normalisation::texte($libelle) === Normalisation::texte($ligne['type']));
        $notes = array_filter([$ligne['notes'], null === $type && '' !== $ligne['type'] ? 'Type : '.$ligne['type'] : '']);
        $navire = (new Navire())->setNom($ligne['bateau'])->setImmatriculation($vide('immatriculation'))->setType($type)
            ->setConstructeur($vide('constructeur'))->setModele($vide('modele'))->setAnnee(ctype_digit($ligne['annee']) ? (int) $ligne['annee'] : null)
            ->setLongueur($vide('longueur'))->setPort($vide('port'))->setPonton($vide('ponton'))->setPlace($vide('place'))
            ->setNotes($notes ? implode("\n", $notes) : null)->venuDUnImport();
        $moteur = (new MoteurNavire())->setModele($vide('moteur'))->setHeures(ctype_digit($ligne['heuresMoteur']) ? (int) $ligne['heuresMoteur'] : null);

        if (!$moteur->estVide()) {
            $navire->addMoteur($moteur);
        }

        return [$navire, (new Proprietaire())->setNom($ligne['proprietaire'])->setTelephone($vide('telephone'))->setEmail($vide('email'))->setAdresse($vide('adresse'))];
    }

    /** @param array<string, string> $ligne */
    private function erreur(array $ligne, Navire $navire, Proprietaire $proprietaire): string
    {
        $messages = [];

        foreach (['annee' => "L'année", 'heuresMoteur' => 'Les heures moteur'] as $cle => $libelle) {
            if ('' !== $ligne[$cle] && !ctype_digit($ligne[$cle])) {
                $messages[] = \sprintf('%s « %s » : seulement des chiffres.', $libelle, $ligne[$cle]);
            }
        }

        foreach (self::sansNavire($ligne) ? [$proprietaire] : [$navire, $proprietaire] as $objet) {
            foreach ($this->validateur->validate($objet) as $violation) {
                $messages[] = (string) $violation->getMessage();
            }
        }

        return implode(' ', $messages);
    }

    /** @param array<string, string> $ligne */
    private function proprietaireConnu(array $ligne): ?Proprietaire
    {
        $nom = Normalisation::texte($ligne['proprietaire']);
        $memes = $this->proprietaires->memesCoordonnees($ligne['telephone'], $ligne['email']);

        if ('' === $ligne['telephone'].$ligne['email']) {
            $memes = $this->proprietaires->findBy(['nomCompare' => $nom]);
        }

        return array_find($memes, static fn (Proprietaire $p) => $p->getNomCompare() === $nom) ?? (1 === \count($memes) ? $memes[0] : null);
    }

    private static function presenter(Navire $navire): string
    {
        return implode(', ', array_filter([$navire->getNom(), $navire->getImmatriculation(), implode(' et ', array_map(static fn (Proprietaire $p) => $p->getNom(), $navire->getProprietaires()))]));
    }
}
