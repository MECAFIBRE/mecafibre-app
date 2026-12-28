<?php

namespace App\Tests\Controller;

use App\Entity\Piece;
use App\Service\CataloguePieces;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PiecesTest extends WebTestCase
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
        $this->dossier = static::getContainer()->getParameter('dossier_photos_pieces');
        (new Filesystem())->remove($this->dossier);
    }

    public function testAjouterUnePiecePuisSesPhotos(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $page = $this->client->request('GET', '/admin/pieces/nouvelle');
        $formulaire = $page->selectButton('Enregistrer et ajouter les photos')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['piece'] = ['nom' => 'Hélice inox', 'categorie' => 'Hélices et embases', 'etat' => 'Occasion', 'prix' => '1850', 'publie' => '1', 'disponible' => '1',
            'caracteristiques' => [['cle' => 'Pas', 'valeur' => '17 pouces']]] + $valeurs['piece'];
        $this->client->request('POST', '/admin/pieces/nouvelle', $valeurs);
        $piece = $this->relire();
        $this->assertResponseRedirects('/admin/pieces/'.$piece->getId().'#photos');

        $this->client->followRedirect();
        $envoi = $this->client->getCrawler()->selectButton('Envoyer les photos')->form();
        $this->client->request('POST', $envoi->getUri(), $envoi->getPhpValues(), ['photos' => [$this->envoi(), $this->envoi(), $this->envoi('<?php echo 1;')]]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'JPEG, PNG ou WebP');
        $this->assertCount(2, glob($this->dossier.'/*'));

        $deuxieme = $this->relire()->getPhotos()[1]->getFichier();
        $this->client->submitForm('Mettre en premier');
        $this->assertSame($deuxieme, $this->relire()->getPhotoPrincipale()->getFichier());

        $this->client->request('GET', '/pieces/helice-inox');
        $this->assertSelectorCount(2, '.galerie img');
        $this->assertSelectorTextContains('dl', '17 pouces');
        $this->client->request('GET', '/pieces');
        $this->assertSelectorTextContains('.carte .prix', '1 850 €');

        // Un prix vide devient « sur demande », et la suppression retire aussi les fichiers
        $this->client->request('GET', '/admin/pieces/'.$piece->getId());
        $this->client->submitForm('Enregistrer', ['piece[prix]' => '']);
        $this->client->request('GET', '/pieces');
        $this->assertSelectorTextContains('.carte .prix', 'Prix sur demande');
        $this->client->request('GET', '/admin/pieces/'.$piece->getId());
        $this->client->submitForm('Supprimer la pièce');
        $this->assertSame([], glob($this->dossier.'/*'));
        $this->assertNull($this->relire());
    }

    public function testFiltresEtPiecesMasquees(): void
    {
        $catalogue = static::getContainer()->get(CataloguePieces::class);

        foreach ([['Sonde', 'Électronique', 'Neuf', true], ['Pompe', 'Hydraulique', 'Occasion', true], ['Secret', 'Hydraulique', 'Neuf', false]] as [$nom, $categorie, $etat, $publie]) {
            $catalogue->enregistrer((new Piece())->setNom($nom)->setReference("REF-$nom")->setCategorie($categorie)->setEtat($etat)->setPublie($publie));
        }

        foreach (['' => 2, '?categorie=Hydraulique' => 1, '?etat=Neuf' => 1, '?q=ref-pompe' => 1, '?q=secret' => 0] as $filtre => $nombre) {
            $this->client->request('GET', '/pieces'.$filtre);
            $this->assertSelectorCount($nombre, '.carte', $filtre);
        }
    }

    public function testFichePiece(): void
    {
        $catalogue = static::getContainer()->get(CataloguePieces::class);
        $catalogue->enregistrer((new Piece())->setNom('Hélice inox')->setReference('HEL-1')->setCategorie('Hélices et embases')->setEtat('Occasion')->setPrix(420));
        $catalogue->enregistrer((new Piece())->setNom('Embase')->setCategorie('Hélices et embases')->setEtat('Neuf'));
        $catalogue->enregistrer((new Piece())->setNom('Sonde')->setCategorie('Électronique')->setEtat('Neuf'));

        $this->client->request('GET', '/pieces');
        $this->client->clickLink('Hélice inox');
        $this->assertSame('/pieces/helice-inox', $this->client->getRequest()->getPathInfo());
        $this->assertSelectorTextContains('.resume', 'HEL-1');
        $this->assertSelectorTextContains('.stock', 'En stock');
        $this->assertSelectorCount(1, '.autres .carte');
        $this->assertSelectorTextContains('.autres .carte h2', 'Embase');

        // Le noyau a redémarré entre deux requêtes : on repart de la base
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(Piece::class)->findOneBy(['nom' => 'Hélice inox'])->setPublie(false);
        $em->flush();
        $this->client->request('GET', '/pieces/helice-inox');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRuptureDeStock(): void
    {
        static::getContainer()->get(CataloguePieces::class)->enregistrer((new Piece())->setNom('Sonde')->setCategorie('Électronique')->setEtat('Neuf'));
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/pieces');
        $this->client->submitForm('Marquer épuisée');
        $this->client->request('GET', '/pieces');
        $this->assertSelectorTextContains('.vendu', 'Épuisée');
    }

    private function envoi(?string $contenu = null): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($chemin, $contenu ?? base64_decode(self::PNG));

        return new UploadedFile($chemin, 'photo.png', test: true);
    }

    private function relire(): ?Piece
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Piece::class)->findOneBy([]);
    }
}
