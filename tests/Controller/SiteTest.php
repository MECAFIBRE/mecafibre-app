<?php

namespace App\Tests\Controller;

use App\Entity\Article;
use App\Service\Articles;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

class SiteTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
    }

    #[DataProvider('pages')]
    public function testPagesPubliques(string $adresse, string $titre): void
    {
        $this->client->request('GET', $adresse);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', $titre);
        $this->assertSelectorNotExists('.apercu');
        $this->assertFalse($this->client->getResponse()->headers->has('Set-Cookie'), 'Un visiteur ne reçoit pas de cookie.');
    }

    public static function pages(): iterable
    {
        yield ['/', "L'atelier naval d'Hendaye"];
        yield ['/activites', "Ce que l'atelier prend en charge"];
        yield ['/bateaux-a-vendre', 'Bateaux à vendre'];
        yield ['/pieces', 'Pièces neuves et occasion'];
        yield ['/actualites', "Journal de l'atelier"];
        yield ['/contact', 'Parlons de votre bateau'];
        yield ['/mentions-legales', 'Mentions légales'];
        yield ['/confidentialite', 'Politique de confidentialité'];
        yield ['/cookies', 'Gestion des cookies'];
    }

    public function testAnciennesAdresses(): void
    {
        $this->importer();

        foreach (['Accueil' => '/', 'Bateaux' => '/bateaux-a-vendre', 'Actualites' => '/actualites', 'Mentions-legales' => '/mentions-legales'] as $ancienne => $nouvelle) {
            $this->client->request('GET', "/fr/$ancienne.dc.html");
            $this->assertResponseRedirects($nouvelle, 301);
        }

        $this->client->request('GET', '/fr/Actualites.dc.html?article=hivernage');
        $this->assertResponseRedirects('/actualites/hivernage', 301);
        $this->client->request('GET', '/fr/Inconnue.dc.html');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testImporterDeuxFoisNeDoublePasLesArticles(): void
    {
        $this->importer();
        $this->importer();
        $this->client->request('GET', '/actualites');
        $this->assertSelectorCount(5, '.carte');
        $this->client->clickLink('Hivernage : ce qu\'il faut faire avant de sortir le bateau de l\'eau');
        $this->assertSelectorExists('.prose h2');
        $this->assertSelectorExists('.article > img');
    }

    public function testArticleMasqueOuProgramme(): void
    {
        $articles = static::getContainer()->get(Articles::class);
        $articles->enregistrer($this->article('Demain')->setDatePublication(new \DateTimeImmutable('+1 day')));
        $articles->enregistrer($this->article('Masqué')->setPublie(false));
        $articles->enregistrer($this->article('Visible'));

        $this->client->request('GET', '/actualites');
        $this->assertSelectorCount(1, '.carte');
        $this->client->request('GET', '/actualites/demain');
        $this->assertResponseStatusCodeSame(404);

        $this->client->loginUser($this->utilisateur(static::getContainer()->get(EntityManagerInterface::class), 'ROLE_ADMIN'));
        $this->client->request('GET', '/actualites/demain');
        $this->assertSelectorTextContains('.apercu', "pas encore visible");
    }

    public function testEcrireUnArticle(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/actualites/nouvel-article');
        $saisie = ['article[titre]' => 'Une <b>nouvelle</b> grue', 'article[categorie]' => 'Atelier', 'article[extrait]' => 'Résumé', 'article[contenu]' => "Texte\n\n## Titre\n\n- un\n- deux"];
        $this->client->submitForm('Enregistrer', $saisie + ['article[datePublication]' => '']);
        $this->assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', $saisie + ['article[datePublication]' => '2026-01-05']);
        $this->assertResponseRedirects();

        $this->client->request('GET', '/actualites');
        $this->assertSelectorTextContains('.carte h2', 'Une <b>nouvelle</b> grue');
        $this->client->clickLink('Une <b>nouvelle</b> grue');
        $this->assertSelectorTextSame('.prose h2', 'Titre');
        $this->assertSelectorCount(2, '.prose li');
    }

    private function article(string $titre): Article
    {
        return (new Article())->setTitre($titre)->setCategorie('Atelier')->setExtrait('Résumé')->setContenu('Texte');
    }

    private function importer(): void
    {
        (new CommandTester((new Application(static::$kernel))->find('app:articles:importer')))->execute([]);
    }
}
