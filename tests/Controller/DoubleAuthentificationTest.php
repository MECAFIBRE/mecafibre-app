<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class DoubleAuthentificationTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const MOT_DE_PASSE = 'MotDePasseTest.2026';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testUnCompteSansCodeEntreAvecSonSeulMotDePasse(): void
    {
        $this->compte('sanscode@example.com');
        $this->seConnecter('sanscode@example.com');

        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    public function testUnCompteAvecCodeNEntrePasAvecLeSeulMotDePasse(): void
    {
        $this->compte('aveccode@example.com', 'SECRETDETESTPOURLESESSAIS');
        $this->seConnecter('aveccode@example.com');

        $this->client->request('GET', '/admin');
        $this->assertResponseRedirects('http://localhost/admin/double-authentification');
    }

    public function testLeBonCodeOuvreLAdmin(): void
    {
        $this->compte('bon@example.com', 'SECRETDETESTPOURLESESSAIS');
        $this->seConnecter('bon@example.com');

        $this->saisirLeCode(TOTP::createFromSecret('SECRETDETESTPOURLESESSAIS')->now());

        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    public function testUnMauvaisCodeNOuvrePas(): void
    {
        $this->compte('mauvais@example.com', 'SECRETDETESTPOURLESESSAIS');
        $this->seConnecter('mauvais@example.com');

        $this->saisirLeCode('000000');

        $this->client->request('GET', '/admin');
        $this->assertResponseRedirects('http://localhost/admin/double-authentification');
    }

    public function testUnCodeDeSecoursOuvreLAdminEtNeSertQuUneFois(): void
    {
        $compte = $this->compte('secours@example.com', 'SECRETDETESTPOURLESESSAIS');
        $compte->setCodesSecours(['1234-5678']);
        $this->em->flush();

        $this->seConnecter('secours@example.com');
        $this->saisirLeCode('1234-5678');
        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();

        // Le client redémarre le noyau à chaque requête : il faut relire le compte dans la base
        $apres = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Utilisateur::class)->findOneBy(['email' => 'secours@example.com']);
        $this->assertSame([], $apres->getCodesSecours(), 'le code de secours doit être consommé');
    }

    public function testLaTabletteDeLAtelierNEstPasConcernee(): void
    {
        $this->compte('atelier@example.com', role: 'ROLE_ATELIER');
        $this->seConnecter('atelier@example.com');

        $this->client->request('GET', '/atelier');
        $this->assertResponseIsSuccessful();
    }

    public function testLaPageMonCompteProposeLActivation(): void
    {
        $this->client->loginUser($this->compte('activation@example.com'));

        $page = $this->client->request('GET', '/admin/mon-compte');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $page->filter('.qr svg'), 'le QR code doit être affiché');
        $this->assertCount(1, $page->filter('form[action$="/activer"] input[name=code]'));
    }

    public function testActiverDemandeUnCodeJusteEtDonneDesCodesDeSecours(): void
    {
        $compte = $this->compte('aactiver@example.com');
        $this->client->loginUser($compte);

        // La clé proposée est lue sur la page : c'est elle que le téléphone enregistre
        $page = $this->client->request('GET', '/admin/mon-compte');
        $cle = $page->filter('.cle')->text();

        $this->client->submitForm('Activer', ['code' => '000000']);
        $this->assertStringContainsString('Ce code ne correspond pas', $this->client->followRedirect()->text());

        $this->client->submitForm('Activer', ['code' => TOTP::createFromSecret($cle)->now()]);
        $suite = $this->client->followRedirect();

        $this->assertStringContainsString('La double authentification est active', $suite->text());
        $this->assertCount(8, $suite->filter('.codes-secours li'), 'huit codes de secours à imprimer');

        $apres = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Utilisateur::class)->findOneBy(['email' => 'aactiver@example.com']);
        $this->assertTrue($apres->isTotpAuthenticationEnabled());
        $this->assertCount(8, $apres->getCodesSecours());
    }

    public function testLaPageDuCodeEstFermeeSansMotDePasseValide(): void
    {
        $this->client->request('GET', '/admin/double-authentification');
        $this->assertResponseRedirects('http://localhost/admin/connexion');
    }

    private function compte(string $email, ?string $secret = null, string $role = 'ROLE_ADMIN'): Utilisateur
    {
        $compte = (new Utilisateur())->setEmail($email)->setPrenomNom('Compte test')->setRoles([$role])->setSecretCode($secret);
        $compte->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::MOT_DE_PASSE));
        $this->em->persist($compte);
        $this->em->flush();

        return $compte;
    }

    private function seConnecter(string $email): void
    {
        $formulaire = $this->client->request('GET', '/admin/connexion')->selectButton('Se connecter')->form();
        $this->client->submit($formulaire, ['email' => $email, 'motdepasse' => self::MOT_DE_PASSE]);
    }

    private function saisirLeCode(string $code): void
    {
        $formulaire = $this->client->request('GET', '/admin/double-authentification')->selectButton('Valider')->form();
        $this->client->submit($formulaire, ['_auth_code' => $code]);
    }
}
