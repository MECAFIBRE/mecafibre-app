<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Service\Courriels;
use App\Tests\BaseDeDonneesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AlerteCourrielTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const EN_PANNE = 'smtp://127.0.0.1:1';
    private const EN_MARCHE = 'roundrobin(null://null)';

    private string $dsn;

    protected function setUp(): void
    {
        $this->dsn = $_ENV['MAILER_DSN'];
    }

    protected function tearDown(): void
    {
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $this->dsn;
        parent::tearDown();
    }

    public function testUnEnvoiNonRegleEstSignale(): void
    {
        $client = $this->client('null://null');
        $client->request('GET', '/admin');
        $this->assertSelectorTextContains('.a-traiter', "Aucun email ne part du site : l'envoi n'est pas réglé");
        $client->request('GET', '/admin/mon-compte');
        $this->assertSelectorNotExists('form[action$="essai-email"]');
        $client->request('GET', '/admin/connexion/mot-de-passe-oublie');
        $this->assertSelectorTextContains('.message-erreur', "Le site ne peut pas encore envoyer d'email");
    }

    public function testUnEchecResteSignaleJusquAUnEssaiReussi(): void
    {
        $client = $this->client(self::EN_MARCHE);
        $client->request('GET', '/admin');
        $this->assertSelectorNotExists('.a-traiter');

        $client = $this->client(self::EN_PANNE);
        $ticket = $this->ticket(static::getContainer()->get('doctrine')->getManager());
        static::getContainer()->get(Courriels::class)->demandeRecue($ticket->setEmail('client@example.com'));
        $client->request('GET', '/admin');
        $this->assertSelectorTextContains('.a-traiter', '2 emails ne sont pas partis');

        $this->essayer($client);
        $this->assertSelectorTextContains('.message-erreur', "L'email d'essai n'est pas parti");
        $this->assertSelectorTextContains('#emails', '3 emails ne sont pas partis');

        $client = $this->client(self::EN_MARCHE, false);
        $client->request('GET', '/admin');
        $this->assertSelectorTextContains('.a-traiter', '3 emails ne sont pas partis');
        $this->essayer($client);
        $this->assertSelectorTextContains('#emails', "Aucun problème d'envoi");
        $client->request('GET', '/admin');
        $this->assertSelectorNotExists('.a-traiter');
    }

    #[DataProvider('demandes')]
    public function testLeClientEstPrevenuDeLEmailSeulementSIlEstParti(string $dsn, string $genre, ?string $texte): void
    {
        $client = $this->client($dsn);
        static::getContainer()->get('cache.rate_limiter')->clear();
        $client->request('GET', '/contact');
        $client->submitForm('Envoyer la demande', [
            'contact[genre]' => $genre, 'contact[bateau]' => 'Jecrhys', 'contact[place]' => 'I49',
            'contact[prenom]' => 'Jean', 'contact[nom]' => 'Fictif', 'contact[telephone]' => '06 39 98 00 00', 'contact[email]' => 'jean@example.com',
            'contact[message]' => 'Le moteur chauffe', 'contact[accord]' => '1',
        ]);
        $client->followRedirect();
        $this->assertResponseIsSuccessful();

        if (null === $texte) {
            $this->assertSelectorNotExists('.confirmation');

            return;
        }

        $this->assertSelectorTextContains('.confirmation', 'jean@example.com');
        $this->assertSelectorTextContains('.confirmation', $texte);
        $this->assertSelectorTextContains('.confirmation', 'Spam');
        $client->reload();
        $this->assertSelectorNotExists('.confirmation');
    }

    public static function demandes(): iterable
    {
        yield 'intervention' => [self::EN_MARCHE, 'intervention', 'lien de suivi personnel'];
        yield 'conseil' => [self::EN_MARCHE, 'conseil', 'récapitule votre demande'];
        yield 'panne' => [self::EN_PANNE, 'intervention', null];
        yield 'non réglé' => ['null://null', 'intervention', null];
    }

    private function client(string $dsn, bool $vider = true): KernelBrowser
    {
        static::ensureKernelShutdown();
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $dsn;
        $client = static::createClient();
        $em = $vider ? $this->viderLaBase() : static::getContainer()->get('doctrine')->getManager();
        $compte = $vider ? $this->utilisateur($em, 'ROLE_ADMIN') : $em->getRepository(Utilisateur::class)->findOneBy([]);

        return $client->loginUser($compte);
    }

    private function essayer(KernelBrowser $client): void
    {
        $jeton = $client->request('GET', '/admin/mon-compte')->filter('#emails input[name=_token]')->attr('value');
        $client->request('POST', '/admin/mon-compte/essai-email', ['_token' => $jeton], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->followRedirect();
    }
}
