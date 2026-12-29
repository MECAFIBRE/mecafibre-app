<?php

namespace App\Tests\Controller;

use App\Entity\Bateau;
use App\Service\AnnoncesBateaux;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class BateauxTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $dossier;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        $this->dossier = static::getContainer()->getParameter('dossier_photos_bateaux');
        (new Filesystem())->remove($this->dossier);
    }

    public function testUneAnnonceCreeeApparaitSurLeSite(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/bateaux/nouveau');
        $saisie = ['bateau[nom]' => 'Vedette 8,10 m', 'bateau[type]' => 'Vedette', 'bateau[annee]' => '2016', 'bateau[port]' => 'Hendaye', 'bateau[prix]' => ''];

        $this->client->submitForm('Enregistrer et ajouter les photos', $saisie);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Indiquez un prix.');

        $this->client->submitForm('Enregistrer et ajouter les photos', ['bateau[prix]' => '54900'] + $saisie);
        $this->assertResponseRedirects();

        $this->client->request('GET', '/bateaux-a-vendre');
        $this->assertSelectorTextContains('.carte h2', 'Vedette 8,10 m');
        $this->assertSelectorTextContains('.carte .prix', '54 900 €');
        $this->client->clickLink('Vedette 8,10 m');
        $this->assertResponseIsSuccessful();
        $this->assertSame('/bateaux-a-vendre/vedette-8-10-m-2016', $this->client->getRequest()->getPathInfo());
    }

    public function testMasquerEtVendre(): void
    {
        $bateau = $this->bateau();
        $admin = $this->utilisateur($this->em, 'ROLE_ADMIN');

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/bateaux');
        $this->client->submitForm('Marquer vendu');
        $this->client->request('GET', '/bateaux-a-vendre');
        $this->assertSelectorNotExists('.carte');
        $this->client->request('GET', '/bateaux-a-vendre?vendus=1');
        $this->assertSelectorTextContains('.vendu', 'Vendu');

        $this->client->request('GET', '/admin/bateaux');
        $this->client->submitForm('Masquer');
        $this->client->request('GET', '/bateaux-a-vendre/'.$bateau->getSlug());
        $this->assertSelectorTextContains('.apercu', 'masquée');

        $this->client->restart();
        $this->client->request('GET', '/bateaux-a-vendre/'.$bateau->getSlug());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPhotos(): void
    {
        $id = $this->bateau()->getId();
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->envoyer($id, [$this->fichier('a.png'), $this->fichier('b.png'), $this->fichier('faux.png', '<?php echo 1;')]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'faux.png');

        [$a, $b] = $this->relire($id)->getPhotos()->map(static fn ($p) => $p->getFichier())->toArray();
        $this->assertCount(2, glob($this->dossier.'/*.png'));

        $this->client->submitForm('Mettre en premier', ['rang' => '0']);
        $this->assertSame($b, $this->relire($id)->getPhotoPrincipale()->getFichier());

        $this->client->followRedirect();
        $this->client->submitForm('Supprimer');
        $this->assertFileDoesNotExist($this->dossier.'/'.$b);
        $this->assertSame($a, $this->relire($id)->getPhotoPrincipale()->getFichier());

        $this->client->followRedirect();
        $this->client->submitForm("Supprimer l'annonce");
        $this->assertSame([], glob($this->dossier.'/*'));
        $this->assertNull($this->relire($id));
    }

    public function testDeuxBateauxDuMemeNomOntChacunLeurAdresse(): void
    {
        $this->assertSame(['open-6-m', 'open-6-m-2'], [$this->bateau()->getSlug(), $this->bateau()->getSlug()]);
    }

    public function testLAtelierNeGerePasLesAnnonces(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ATELIER'));
        $this->client->request('GET', '/admin/bateaux');
        $this->assertResponseStatusCodeSame(403);
    }

    private function bateau(): Bateau
    {
        $bateau = (new Bateau())->setNom('Open 6 m')->setType('Open')->setPort('Hendaye')->setPrix(20000);
        static::getContainer()->get(AnnoncesBateaux::class)->enregistrer($bateau);

        return $bateau;
    }

    private function fichier(string $nom, ?string $contenu = null): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($chemin, $contenu ?? base64_decode(self::PNG));

        return new UploadedFile($chemin, $nom, test: true);
    }

    /** @param list<UploadedFile> $fichiers */
    private function envoyer(int $id, array $fichiers): void
    {
        $this->client->request('GET', "/admin/bateaux/$id");
        $this->client->request('POST', "/admin/bateaux/$id/photos", ['_token' => 'csrf-token'], ['photos' => $fichiers], ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseRedirects();
    }

    private function relire(int $id): ?Bateau
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Bateau::class, $id);
    }

    public function testListeDesTravauxSansTiretsSaisis(): void
    {
        $bateau = (new Bateau())->setTravaux("- Antifouling\r\n• Anodes neuves\n-\nMoteur 8-10 ch révisé");
        $this->assertSame(['Antifouling', 'Anodes neuves', 'Moteur 8-10 ch révisé'], $bateau->getListeTravaux());
    }
}
