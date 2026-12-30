<?php

namespace App\Tests\Controller;

use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\PhotoNavire;
use App\Entity\Proprietaire;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class NavireTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
    }

    public function testLesNaviresSontReservesAuxAdmins(): void
    {
        $navire = $this->navire('Mouette', 'Alix Fictif');
        $adresses = ['/admin/navires', '/admin/navires/'.$navire->getId(), '/admin/navires/ressemblants?nom=Mouette', '/admin/navires/proprietaires'];

        foreach ($adresses as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertResponseRedirects('/admin/connexion', message: $adresse);
        }

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ATELIER'));

        foreach ($adresses as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertResponseStatusCodeSame(403, $adresse);
        }
    }

    public function testLeNomEtLeProprietaireSuffisent(): void
    {
        $this->connecter();
        $this->client->request('GET', '/admin/navires/nouveau');
        $this->client->submitForm('Enregistrer', ['navire[nom]' => 'Mouette']);
        $this->assertResponseStatusCodeSame(422, 'sans propriétaire');

        $this->client->submitForm('Enregistrer', ['navire[nom]' => '', 'navire[proprietaire][nouveau][nom]' => 'Alix Fictif']);
        $this->assertResponseStatusCodeSame(422, 'sans nom de bateau');

        $this->client->submitForm('Enregistrer', ['navire[nom]' => 'Mouette', 'navire[proprietaire][nouveau][nom]' => 'Alix Fictif']);
        $texte = $this->client->followRedirect()->text();

        $this->assertStringContainsString('Mouette', $texte);
        $this->assertStringContainsString('Alix Fictif', $texte);
        $this->assertStringContainsString('Ajout manuel par Compte test', $texte);
    }

    public function testUneFicheRessemblanteDemandeUneConfirmation(): void
    {
        $this->navire('Mouette', 'Alix Fictif', 'ST C30893');
        $this->connecter();

        $this->client->request('GET', '/admin/navires/nouveau');
        $page = $this->client->submitForm('Enregistrer', [
            'navire[nom]' => 'Tout autre nom', 'navire[immatriculation]' => 'st-c30893', 'navire[proprietaire][nouveau][nom]' => 'Sacha Fictif',
        ]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('ST C30893, Alix Fictif', $page->filter('.ressemblance')->text());
        $this->assertSame(1, $this->nombre(Navire::class));
        $this->assertSame(1, $this->nombre(Proprietaire::class), 'rien ne doit être créé avant la confirmation');

        $this->client->submitForm('Enregistrer', ['navire[forcer]' => true]);
        $this->assertResponseRedirects();
        $this->assertSame(2, $this->nombre(Navire::class));
    }

    public function testDeuxBateauxDuMemeNomRestentSepares(): void
    {
        $premier = $this->navire('Mouette', 'Alix Fictif');
        $second = $this->navire('MOUETTE', 'Sacha Fictif');
        $this->connecter();

        foreach ([[$premier, 'Alix Fictif', 'Sacha Fictif'], [$second, 'Sacha Fictif', 'Alix Fictif']] as [$navire, $sien, $autre]) {
            $page = $this->client->request('GET', '/admin/navires/'.$navire->getId());
            $this->assertStringContainsString($sien, $page->filter('.proprietaire')->text());
            $this->assertStringNotContainsString($autre, $page->filter('.proprietaire')->text());
        }
    }

    public function testLAvertissementPendantLaSaisie(): void
    {
        $navire = $this->navire('Belle Étoile', 'Alix Fictif', telephone: '06 39 98 00 01');
        $this->connecter();

        foreach (['nom=belle-etoille' => true, 'nom=Belle+Etoile' => true, 'nom=Grand+Large' => false, 'nom=' => false, 'telephone=%2B33639980001' => true, 'nom=Belle+Etoile&sauf='.$navire->getId() => false] as $saisie => $attendu) {
            $this->client->request('GET', '/admin/navires/ressemblants?'.$saisie);
            $this->assertResponseIsSuccessful();
            $this->assertSame($attendu, '' !== trim((string) $this->client->getResponse()->getContent()), $saisie);
        }
    }

    public function testUnNouveauProprietaireAuxMemesCoordonneesEstSignale(): void
    {
        $this->navire('Mouette', 'Alix Fictif', telephone: '06 39 98 00 01');
        $this->connecter();
        $this->client->request('GET', '/admin/navires/nouveau');
        $page = $this->client->submitForm('Enregistrer', [
            'navire[nom]' => 'Grand Large', 'navire[proprietaire][nouveau][nom]' => 'A. Fictif', 'navire[proprietaire][nouveau][telephone]' => '+33639980001',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('Alix Fictif', $page->filter('.ressemblance')->text());
    }

    public function testLaRecherche(): void
    {
        $this->navire('Belle Étoile', 'Alix Dupont', 'ST C30893', '06 39 98 00 01');
        $this->navire('Grand Large', 'Sacha Martin', 'BA 12345', '06 39 98 00 02');
        $this->connecter();

        foreach (['belle etoile', 'BELLE-ETOILE', 'dupont', 'st-c30893', '0639980001', '06 39 98 00 01', '+33 6 39 98 00 01', 'etoile dupont'] as $recherche) {
            $page = $this->client->request('GET', '/admin/navires?'.http_build_query(['q' => $recherche]));
            $this->assertSame(['Belle Étoile'], $page->filter('.lignes h2')->each(static fn ($titre) => $titre->text()), $recherche);
        }

        foreach (['etoile martin', '%', "'", '---'] as $recherche) {
            $page = $this->client->request('GET', '/admin/navires?'.http_build_query(['q' => $recherche]));
            $this->assertResponseIsSuccessful();
            $this->assertCount(0, $page->filter('.lignes h2'), $recherche);
        }
    }

    public function testLaFicheCompleteSeModifie(): void
    {
        $navire = $this->navire('Mouette', 'Alix Fictif');
        $navire->addMoteur((new MoteurNavire())->setMarque('Ancien moteur'));
        $this->em->flush();
        $id = $navire->getId();
        $this->connecter();

        $page = $this->client->request('GET', "/admin/navires/$id/modifier");
        $form = $page->selectButton('Enregistrer')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['navire'] = ['immatriculation' => 'ST C1', 'situation' => 'a_sec', 'annee' => '2008', 'helice' => '14 x 19', 'clesAtelier' => '1', 'crochet' => '12',
            'moteurs' => [1 => ['marque' => 'Moteur A', 'heures' => '420'], 2 => ['marque' => 'Moteur B'], 3 => ['marque' => '']]] + $valeurs['navire'];
        $this->client->request('POST', $form->getUri(), $valeurs);
        $texte = $this->client->followRedirect()->text();

        foreach (['ST C1', 'À sec', '2008', '14 x 19', 'crochet 12', 'Moteur A', '420', 'Moteur B'] as $attendu) {
            $this->assertStringContainsString($attendu, $texte);
        }

        $this->assertStringNotContainsString('Ancien moteur', $texte);
        $this->assertSame(2, $this->nombre(MoteurNavire::class), 'une ligne vide ne crée pas de moteur');
    }

    public function testUnNavireGardeToujoursUnProprietaire(): void
    {
        $navire = $this->navire('Mouette', 'Alix Fictif');
        $this->connecter();
        $adresse = '/admin/navires/'.$navire->getId();

        $this->client->request('GET', $adresse);
        $this->client->submitForm('Ajouter', ['form[proprietaire][nouveau][nom]' => 'Sacha Fictif']);
        $page = $this->client->followRedirect();
        $this->assertCount(2, $page->filter('.proprietaire'));

        $retirer = $page->selectButton('Retirer');
        $this->assertCount(2, $retirer);
        $this->client->submit($retirer->eq(0)->form());
        $page = $this->client->followRedirect();
        $this->assertCount(1, $page->filter('.proprietaire'));
        $this->assertStringContainsString('Sacha Fictif', $page->filter('.proprietaire')->text());

        $this->client->submit($retirer->eq(1)->form());
        $this->assertStringContainsString('garde toujours un propriétaire', $this->client->followRedirect()->text());
    }

    public function testLesPhotosRestentPrivees(): void
    {
        $navire = $this->navire('Mouette', 'Alix Fictif');
        $this->connecter();
        $page = $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $image = tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg(imagecreatetruecolor(20, 20), $image);
        $form = $page->selectButton('Envoyer les photos')->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => [new UploadedFile($image, 'mouette.jpg', test: true)]]);

        $adresse = $this->client->followRedirect()->filter('.photos img')->attr('src');
        $this->client->request('GET', $adresse);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/jpeg');

        $this->client->request('GET', '/admin/deconnexion');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $adresse);
        $this->assertResponseRedirects('/admin/connexion');
    }

    public function testSupprimerUnNavireGardeSonProprietaire(): void
    {
        $navire = $this->navire('Mouette', 'Alix Fictif');
        $navire->addMoteur((new MoteurNavire())->setMarque('Moteur A'));
        $this->em->flush();
        $this->connecter();

        $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $this->client->submitForm('Supprimer le navire');
        $this->client->followRedirect();

        $this->assertSame([0, 0, 0, 1], array_map($this->nombre(...), [Navire::class, MoteurNavire::class, PhotoNavire::class, Proprietaire::class]));
    }

    private function navire(string $nom, string $proprietaire, ?string $immatriculation = null, ?string $telephone = null): Navire
    {
        $navire = (new Navire())->setNom($nom)->setImmatriculation($immatriculation);
        static::getContainer()->get(Navires::class)->creer($navire, (new Proprietaire())->setNom($proprietaire)->setTelephone($telephone), 'Compte test');

        return $navire;
    }

    private function connecter(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
    }

    private function nombre(string $classe): int
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getRepository($classe)->count([]);
    }
}
