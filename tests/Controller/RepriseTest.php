<?php

namespace App\Tests\Controller;

use App\Entity\Intervention;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use App\Service\ExportNavires;
use App\Service\ImportClients;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Reprise des anciens tickets, import de clients et exports. */
class RepriseTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->utilisateur($this->viderLaBase(), 'ROLE_ADMIN'));
    }

    public function testLesAnciensTicketsSeRangentApresValidation(): void
    {
        $em = $this->em();
        $this->navire('Belle Étoile', (new Proprietaire())->setNom('Sacha Fictif')->setTelephone('06 39 98 00 05'));
        $premier = $this->ticket($em, 'Mouette')->setStatut(Ticket::STATUT_TERMINE)->setTermineLe(new \DateTimeImmutable('-1 year'))->setDureeReelle(60);
        $second = $this->ticket($em, 'MOUETTE');
        $connu = $this->ticket($em, 'Belle Etoile')->setTelephone('0639980005');
        $doute = $this->ticket($em, 'Belle Etoille')->setTelephone('06 39 98 00 06');
        $spam = $this->ticket($em, 'Faux bateau')->setSpam(true);
        $em->flush();
        $ids = array_map(static fn (Ticket $t) => $t->getId(), [$premier, $second, $connu, $doute, $spam]);

        $this->assertStringContainsString('4 anciens tickets', $this->client->request('GET', '/admin/navires')->text());
        $page = $this->client->clickLink("Voir l'aperçu de la reprise");
        $choix = [];

        foreach ($page->filter('.reprise select') as $select) {
            $choix[$select->getAttribute('name')] = (new Crawler($select))->filter('option[selected]')->count() ? (new Crawler($select))->filter('option[selected]')->attr('value') : '';
        }

        $this->assertSame(["choix[$ids[0]-$ids[1]]" => 'nouveau', "choix[$ids[2]]" => '1', "choix[$ids[3]]" => ''], $choix);
        $this->assertSame(1, $this->nombre(Navire::class), "l'aperçu ne crée rien");

        $this->client->submitForm('Enregistrer ces choix');
        $em = $this->em();
        $em->clear();
        [$premier, $second, $connu, $doute, $spam] = array_map(static fn (int $id) => $em->find(Ticket::class, $id), $ids);
        $this->assertSame('MOUETTE', $premier->getNavire()->getNom());
        $this->assertSame($premier->getNavire(), $second->getNavire());
        $this->assertFalse($premier->getNavire()->isAVerifier());
        $this->assertSame('Belle Étoile', $connu->getNavire()->getNom());
        $this->assertSame([null, null], [$doute->getNavire(), $spam->getNavire()]);

        $texte = $this->client->request('GET', '/admin/navires')->text();
        $this->assertStringContainsString("Un ancien ticket n'est relié", $texte);
        $this->assertStringNotContainsString('Interventions à valider', $texte);
    }

    public function testImportExcelAvecApercuEtDoublons(): void
    {
        $this->navire('Mouette', (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01'), 'ST C1')->setPort('Hendaye');
        $this->em()->flush();
        $fichier = $this->excel([
            // Les colonnes peuvent être dans un autre ordre que le modèle
            ['Propriétaire', 'Nom du bateau', 'Immatriculation', 'Téléphone', 'Email', 'Année', 'Port', 'Type', 'Moteur', 'Heures moteur'],
            ['Alix Fictif', 'Mouette', 'st-c1', '', '', '', 'Socoa', '', '', ''],
            ['Alix Fictif', 'Grand Large', '', 639980001, '', 1985, '', 'voilier', 'Moteur A', 1200],
            ['Camille Fictif', 'Petrel', '', '06 39 98 00 03', '', '', '', '', '', ''],
            ['Camille Fictif', 'Pétrel', '', '', '', '', '', '', '', ''],
            ['', 'Sans propriétaire', '', '', '', '', '', '', '', ''],
            ['Dominique Fictif', 'Goéland', '', '', 'pas un email', 'vieux', '', '', '', ''],
        ]);

        $page = $this->apercu($fichier, 'clients.xlsx');
        $etats = $page->filter('tbody tr td:last-child span')->each(static fn (Crawler $n) => $n->text());
        $this->assertSame(['Déjà enregistré', 'Nouveau', 'Nouveau', 'À vérifier', 'À corriger', 'À corriger'], $etats);
        $this->assertCount(2, $page->filter('input[name="garder[]"][checked]'));
        $this->assertSame(1, $this->nombre(Navire::class), "l'aperçu n'enregistre rien");

        $this->client->submitForm('Ajouter les lignes cochées');
        $em = $this->em();
        $em->clear();
        $this->assertSame(3, $this->nombre(Navire::class));
        $this->assertSame(2, $this->nombre(Proprietaire::class), 'Alix est retrouvé par son téléphone, sans le zéro perdu par Excel');
        $grandLarge = $em->getRepository(Navire::class)->findOneBy(['nom' => 'Grand Large']);
        $this->assertSame(['voilier', 1985, 1200, 'import', false], [$grandLarge->getType(), $grandLarge->getAnnee(), $grandLarge->getMoteurs()->first()->getHeures(), $grandLarge->getOrigine(), $grandLarge->isAVerifier()]);
        $this->assertSame('Hendaye', $em->getRepository(Navire::class)->findOneBy(['nom' => 'Mouette'])->getPort(), 'une fiche existante ne change pas');
    }

    public function testImportDeClientsSansBateau(): void
    {
        $this->navire('Mouette', (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01'));
        $fichier = $this->excel([
            ['Nom du bateau', 'Propriétaire', 'Téléphone', 'Email', 'Adresse', 'Port'],
            ['', 'ALIX FICTIF', '+33 6 39 98 00 01', '', '', ''],
            ['', 'Alix Fictif', '06 39 98 00 08', '', '', ''],
            ['', 'Camille Fictif', '', 'camille@example.com', '1 rue Fictive, 64700 Hendaye', ''],
            ['', 'Camille et Sacha', '', 'Camille@example.com', '', ''],
            ['', 'Dominique Fictif', '', '', '', ''],
            ['', 'Sacha Fictif', '', '', '', 'Hendaye'],
        ]);

        $page = $this->apercu($fichier, 'clients.xlsx');
        $etats = $page->filter('tbody tr td:last-child span')->each(static fn (Crawler $n) => $n->text());
        $this->assertSame(['Déjà enregistré', 'À vérifier', 'Nouveau', 'À vérifier', 'Nouveau', 'À corriger'], $etats);

        $this->client->submitForm('Ajouter les lignes cochées');
        $this->assertResponseRedirects('/admin/navires/proprietaires');
        $texte = $this->client->followRedirect()->text();
        $this->assertStringContainsString('Clients sans bateau ajoutés : 2.', $texte);
        $this->assertSame([1, 3], [$this->nombre(Navire::class), $this->nombre(Proprietaire::class)]);

        // Un second envoi du même fichier n'ajoute rien
        $this->apercu($fichier, 'clients.xlsx');
        $this->client->submitForm('Ajouter les lignes cochées');
        $this->assertSame(3, $this->nombre(Proprietaire::class));

        // Le client se choisit ensuite pour un nouveau navire
        $page = $this->client->request('GET', '/admin/navires/nouveau');
        $this->assertStringContainsString('Camille Fictif', $page->filter('form.formulaire')->text());
    }

    public function testImportCsvDeWindowsEtFichiersRefuses(): void
    {
        $fichier = $this->fichier(mb_convert_encoding("Nom du bateau;Propriétaire;Téléphone\r\nÉtoile;Alix Fictif;0639980001\r\n", 'Windows-1252', 'UTF-8'));
        $page = $this->apercu($fichier, 'clients.csv');
        $this->assertStringContainsString('Étoile', $page->filter('tbody')->text());

        foreach ([['Titre;Autre', 'a.csv', 'La première ligne'], ['pas un fichier Excel', 'a.xlsx', "ne s'ouvre pas"], ['%PDF', 'a.pdf', 'Choisissez un fichier'], ['Nom du bateau;Propriétaire', 'vide.csv', 'aucun client']] as [$contenu, $nom, $message]) {
            $this->apercu($this->fichier($contenu), $nom);
            $this->assertStringContainsString($message, $this->client->followRedirect()->text(), $nom);
        }
    }

    public function testLeModeleSeRelit(): void
    {
        $this->client->request('GET', '/admin/navires/import/modele');
        $this->assertResponseIsSuccessful();
        $chemin = $this->fichier('');
        static::getContainer()->get(ImportClients::class)->ecrireModele($chemin);
        $lecteur = new Reader();
        $lecteur->open($chemin);

        foreach ($lecteur->getSheetIterator() as $feuille) {
            foreach ($feuille->getRowIterator() as $ligne) {
                $this->assertSame(array_values(ImportClients::COLONNES), $ligne->toArray());
                break 2;
            }
        }

        $lecteur->close();
    }

    public function testLesExportsNeRevelentPasTrop(): void
    {
        $alix = (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01')->setEmail('alix@example.com');
        $navire = $this->navire('Mouette', $alix, 'ST C1')->setNotes('=SECRET()')->addMoteur((new MoteurNavire())->setMarque('Moteur A'));
        static::getContainer()->get(Navires::class)->changerProprietaire($navire, [$navire->getProprietes()->first()], (new Proprietaire())->setNom('Sacha Fictif')->setTelephone('+33 6 39 98 00 02'), new \DateTimeImmutable('-1 day'));
        $em = $this->em();
        $this->ticket($em, 'Mouette')->setNavire($navire)->setDescription('Appelez-moi au 06 39 98 00 01')->setStatut(Ticket::STATUT_TERMINE)->setTermineLe(new \DateTimeImmutable());
        $em->persist((new Intervention($navire))->setJour(new \DateTimeImmutable('2025-01-01'))->setType('mecanique')->setDescription('Turbine changée')->signer('Compte test', new \DateTimeImmutable()));
        $em->flush();

        $html = static::getContainer()->get(ExportNavires::class)->pagePdf($navire);
        $this->assertStringContainsString('Turbine changée', $html);

        foreach (['06 39 98', 'alix@example.com', 'Alix', 'Sacha', 'SECRET', 'Compte test'] as $prive) {
            $this->assertStringNotContainsString($prive, $html);
        }

        $this->client->request('GET', '/admin/navires/'.$navire->getId().'/historique.pdf');
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/navires/export');
        $csv = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString("'=SECRET()", $csv, 'un tableur ne doit pas exécuter une note');
        $this->assertStringNotContainsString('alix@example.com', $csv);
        $lignes = static::getContainer()->get(ImportClients::class)->lire($this->fichier($csv), 'csv');
        $this->assertSame(['Mouette', '+33 6 39 98 00 02', '=SECRET()'], [$lignes[0]['bateau'], $lignes[0]['telephone'], $lignes[0]['notes']]);
    }

    private function apercu(string $chemin, string $nom): Crawler
    {
        $form = $this->client->request('GET', '/admin/navires/import')->selectButton("Voir l'aperçu")->form();

        return $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['fichier' => new UploadedFile($chemin, $nom, test: true)]);
    }

    /** @param list<list<string|int>> $lignes */
    private function excel(array $lignes): string
    {
        $ecrivain = new Writer();
        $ecrivain->openToFile($chemin = $this->fichier(''));
        $ecrivain->addRows(array_map(Row::fromValues(...), $lignes));
        $ecrivain->close();

        return $chemin;
    }

    private function fichier(string $contenu): string
    {
        file_put_contents($chemin = tempnam(sys_get_temp_dir(), 'import'), $contenu);

        return $chemin;
    }

    private function navire(string $nom, Proprietaire $proprietaire, ?string $immatriculation = null): Navire
    {
        $navire = (new Navire())->setNom($nom)->setImmatriculation($immatriculation);
        static::getContainer()->get(Navires::class)->creer($navire, $proprietaire, 'Compte test');

        return $navire;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function nombre(string $classe): int
    {
        return $this->em()->getRepository($classe)->count([]);
    }
}
