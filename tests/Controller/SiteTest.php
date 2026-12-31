<?php

namespace App\Tests\Controller;

use App\Entity\Article;
use App\Entity\Bateau;
use App\Service\AnnoncesBateaux;
use App\Service\Articles;
use App\Site\Activites;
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
        yield ['/activites/mecanique-bateau', 'Mécanique bateau à Hendaye'];
        yield ['/activites/reparation-coque-polyester', 'Réparation de coque polyester'];
        yield ['/bateaux-a-vendre', 'Bateaux à vendre'];
        yield ['/pieces', 'Pièces neuves et occasion'];
        yield ['/actualites', "Journal de l'atelier"];
        yield ['/contact', 'Parlons de votre bateau'];
        yield ['/mentions-legales', 'Mentions légales'];
        yield ['/confidentialite', 'Politique de confidentialité'];
        yield ['/cookies', 'Gestion des cookies'];
    }

    public function testAucuneAffirmationRetiree(): void
    {
        $this->importer();
        $this->client->request('GET', '/sitemap.xml');
        $plan = simplexml_load_string($this->client->getResponse()->getContent());

        foreach ($plan->url as $page) {
            $this->client->request('GET', (string) $page->loc);
            $this->assertDoesNotMatchRegularExpression('/La Rochelle|Bidassoa|prioritaire|température contrôlée|agréé|certifié|Plaisance, France/u', $this->client->getResponse()->getContent(), (string) $page->loc);
        }
    }

    public function testCoordonneesIdentiquesPartout(): void
    {
        $page = $this->client->request('GET', '/contact');
        $donnees = json_decode($page->filter('script[type="application/ld+json"]')->text(null, false), true, flags: \JSON_THROW_ON_ERROR);
        $this->assertSelectorTextContains('aside', $donnees['address']['streetAddress']);
        $this->assertSelectorTextContains('footer', $donnees['address']['streetAddress']);
        $this->assertSame([['08:00', '12:00'], ['13:00', '18:00']], array_map(static fn ($h) => [$h['opens'], $h['closes']], $donnees['openingHoursSpecification']));
        $this->assertSelectorTextContains('aside', '8 h à 12 h et 13 h à 18 h');

        // Chaque ville annoncée aux moteurs est visible sur l'accueil
        $texte = $this->client->request('GET', '/')->filter('main')->text();
        foreach ($donnees['areaServed'] as $lieu) {
            $this->assertStringContainsString($lieu, $texte);
        }

        $this->client->request('GET', '/mentions-legales');
        $this->assertSelectorTextContains('main', 'Siège social : 2 rue de la Plaine');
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

    public function testSitemapNeCiteQueLesPagesVisibles(): void
    {
        $this->importer();
        $annonces = static::getContainer()->get(AnnoncesBateaux::class);
        $annonces->enregistrer($this->bateau('Visible'));
        $annonces->enregistrer($this->bateau('Masque')->setPublie(false));
        $annonces->enregistrer($this->bateau('Parti')->setVendu(true));

        $this->client->request('GET', '/sitemap.xml');
        $this->assertResponseHeaderSame('Content-Type', 'application/xml');
        $plan = simplexml_load_string($this->client->getResponse()->getContent());
        $adresses = array_map(static fn ($page) => parse_url((string) $page->loc, \PHP_URL_PATH), iterator_to_array($plan->url, false));
        $this->assertCount(6 + \count(Activites::TOUTES) + 1 + 5, $adresses);
        $this->assertContains('/bateaux-a-vendre/visible-2016', $adresses);

        foreach ($adresses as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertResponseIsSuccessful($adresse);
            $this->assertSelectorNotExists('meta[name=robots]', $adresse);
            $this->assertSame('http://localhost'.$adresse, $this->client->getCrawler()->filter('link[rel=canonical]')->attr('href'));
            $titres[] = $this->client->getCrawler()->filter('title')->text();
            $resumes[] = $this->client->getCrawler()->filter('meta[name=description]')->attr('content');
        }

        $this->assertSame($titres, array_unique($titres), 'Chaque page a son propre titre.');
        $this->assertSame($resumes, array_unique($resumes), 'Chaque page a son propre résumé.');
        $this->client->request('GET', '/robots.txt');
        $this->assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $this->client->getResponse()->getContent());
    }

    public function testListesFiltreesHorsDesMoteurs(): void
    {
        foreach (['/pieces?q=helice', '/bateaux-a-vendre?type=Voilier', '/actualites?categorie=Atelier'] as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertSelectorExists('meta[name=robots][content^=noindex]');
            $this->assertSame('http://localhost'.parse_url($adresse, \PHP_URL_PATH), $this->client->getCrawler()->filter('link[rel=canonical]')->attr('href'));
        }
    }

    public function testDonneesStructurees(): void
    {
        static::getContainer()->get(AnnoncesBateaux::class)->enregistrer($this->bateau('</script><b>Izarra'));
        $this->client->request('GET', '/bateaux-a-vendre/script-b-izarra-2016');
        $donnees = $this->client->getCrawler()->filter('script[type="application/ld+json"]')->each(static fn ($balise) => json_decode($balise->text(null, false), true, flags: \JSON_THROW_ON_ERROR));
        $this->assertSame(['Product', 'BreadcrumbList'], array_column($donnees, '@type'));
        $this->assertSame('</script><b>Izarra', $donnees[0]['name']);
        $this->assertSame(54900, $donnees[0]['offers']['price']);
        $this->client->request('GET', '/');
        $this->assertStringContainsString('LocalBusiness', $this->client->getCrawler()->filter('script[type="application/ld+json"]')->text(null, false));
    }

    private function bateau(string $nom): Bateau
    {
        return (new Bateau())->setNom($nom)->setType('Vedette')->setAnnee('2016')->setPort('Hendaye')->setPrix(54900);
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
