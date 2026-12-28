<?php

namespace App\Tests\Controller;

use App\Entity\Piece;
use App\Service\CataloguePieces;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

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

    public function testAjouterPuisModifierUnePieceAvecPhoto(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/pieces/nouvelle');
        $saisie = ['piece[nom]' => 'Hélice inox', 'piece[categorie]' => 'Hélices et embases', 'piece[etat]' => 'Occasion', 'piece[prix]' => '1850'];

        $this->client->submitForm('Enregistrer', $saisie + ['piece[fichierPhoto]' => $this->fichier('<?php echo 1;')]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.photo-piece', 'JPEG, PNG ou WebP');

        $this->client->submitForm('Enregistrer', $saisie + ['piece[fichierPhoto]' => $this->fichier()]);
        $this->assertResponseRedirects('/admin/pieces');
        $piece = $this->relire();
        $premiere = $this->dossier.'/'.$piece->getPhoto();
        $this->assertFileExists($premiere);

        $this->client->request('GET', '/pieces');
        $this->assertSelectorTextContains('.carte h2', 'Hélice inox');
        $this->assertSelectorTextContains('.carte .prix', '1 850 €');
        $this->assertSelectorExists('.carte img');

        // Remplacer la photo supprime l'ancien fichier, et un prix vide devient « sur demande »
        $this->client->request('GET', '/admin/pieces/'.$piece->getId());
        $this->client->submitForm('Enregistrer', ['piece[prix]' => '', 'piece[fichierPhoto]' => $this->fichier()]);
        $this->assertFileDoesNotExist($premiere);
        $this->assertCount(1, glob($this->dossier.'/*'));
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

    private function fichier(?string $contenu = null): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'photo').'.png';
        file_put_contents($chemin, $contenu ?? base64_decode(self::PNG));

        return $chemin;
    }

    private function relire(): ?Piece
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Piece::class)->findOneBy([]);
    }
}
