<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Service\Courriels;
use App\Tests\BaseDeDonneesTrait;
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
