<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class MotDePasseTest extends WebTestCase
{
    use BaseDeDonneesTrait;
    use ClockSensitiveTrait;

    private const ANCIEN = 'MotDePasseTest.2026';
    private const NOUVEAU = 'quatre Mots fictifs 2027';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();

        $compte = (new Utilisateur())->setEmail('admin@example.com')->setPrenomNom('Compte test')->setRoles(['ROLE_ADMIN']);
        $compte->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::ANCIEN));
        $this->em->persist($compte);
        $this->em->flush();
    }

    public function testChangerSonMotDePasseSansEtreDeconnecte(): void
    {
        $this->connecter(self::ANCIEN);
        $this->changer(self::ANCIEN, self::NOUVEAU);
        $this->assertResponseRedirects('/admin/mon-compte');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message', 'Votre mot de passe est changé');

        $this->client->request('GET', '/admin/deconnexion');
        $this->assertFalse($this->connecter(self::ANCIEN));
        $this->assertTrue($this->connecter(self::NOUVEAU));
    }

    #[DataProvider('refus')]
    public function testUnChangementRefuse(string $actuel, string $nouveau, string $confirmation, string $message): void
    {
        $this->connecter(self::ANCIEN);
        $this->changer($actuel, $nouveau, $confirmation);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('main', $message);
        $this->assertTrue($this->motDePasseEst(self::ANCIEN));
    }

    public static function refus(): iterable
    {
        yield 'actuel faux' => ['mauvais', self::NOUVEAU, self::NOUVEAU, "Ce n'est pas votre mot de passe actuel."];
        yield 'trop court' => [self::ANCIEN, 'Court.1', 'Court.1', 'Il faut 12 caractères au moins.'];
        yield 'trop simple' => [self::ANCIEN, 'aaaaaaaaaaaaaa', 'aaaaaaaaaaaaaa', 'Ce mot de passe est trop simple.'];
        yield 'différents' => [self::ANCIEN, self::NOUVEAU, self::NOUVEAU.'x', 'ne sont pas identiques'];
    }

    public function testLeMotDePasseActuelNeSeDevinePas(): void
    {
        $this->connecter(self::ANCIEN);

        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->changer('mauvais', self::NOUVEAU);
            $this->assertResponseStatusCodeSame(422);
        }

        $this->changer(self::ANCIEN, self::NOUVEAU);
        $this->assertResponseStatusCodeSame(429);
        $this->assertTrue($this->motDePasseEst(self::ANCIEN));
    }

    public function testLeLienRecuParEmailNeSertQuUneFois(): void
    {
        $lien = $this->lien('Admin@Example.com');
        $this->client->request('GET', $lien);
        $this->assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer', ['mot_de_passe[nouveau][first]' => self::NOUVEAU, 'mot_de_passe[nouveau][second]' => self::NOUVEAU]);
        $this->assertResponseRedirects('/admin/connexion');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message', 'Connectez-vous avec le nouveau');

        $this->client->request('GET', $lien);
        $this->assertSelectorTextContains('h1', 'Ce lien ne marche plus');
        $this->assertTrue($this->connecter(self::NOUVEAU));
    }

    public function testUnLienExpireOuModifieEstRefuse(): void
    {
        $lien = $this->lien('admin@example.com');

        foreach ([$lien.'x', preg_replace('/expire=\d+/', 'expire=9999999999', $lien), str_replace('compte=1', 'compte=2', $lien), '/admin/connexion/nouveau-mot-de-passe'] as $faux) {
            $this->client->request('GET', $faux);
            $this->assertSelectorTextContains('h1', 'Ce lien ne marche plus', $faux);
        }

        static::mockTime('+61 minutes');
        $this->client->request('GET', $lien);
        $this->assertSelectorTextContains('h1', 'Ce lien ne marche plus');
    }

    public function testUneAdresseInconnueRecoitLaMemeReponse(): void
    {
        $this->demander('admin@example.com');
        $connue = $this->client->getCrawler()->filter('main')->text();
        $this->assertEmailCount(1);
        $this->demander('inconnu@example.com');
        // Le compteur garde les messages des requêtes précédentes
        $this->assertEmailCount(1);
        $this->assertSame($connue, $this->client->getCrawler()->filter('main')->text());
    }

    public function testLesDemandesDeLienSontLimitees(): void
    {
        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->demander('admin@example.com');
            $this->assertResponseIsSuccessful();
        }

        $this->demander('admin@example.com');
        $this->assertResponseStatusCodeSame(429);
        $this->assertEmailCount(5);
    }

    private function demander(string $email): void
    {
        $jeton = $this->client->request('GET', '/admin/connexion')->filter('input[name=_csrf_token]')->attr('value');
        $this->client->request('POST', '/admin/connexion/mot-de-passe-oublie', ['_token' => $jeton, 'email' => $email], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    private function lien(string $email): string
    {
        $this->demander($email);
        $this->assertResponseIsSuccessful();
        $this->assertEmailCount(1);
        $message = $this->getMailerMessage();
        $this->assertEmailAddressContains($message, 'To', 'admin@example.com');
        preg_match('#http://localhost(/admin/connexion/nouveau-mot-de-passe\?\S+)#', $message->getTextBody(), $morceaux);

        return $morceaux[1];
    }

    private function changer(string $actuel, string $nouveau, ?string $confirmation = null): void
    {
        $this->client->request('GET', '/admin/mon-compte/mot-de-passe');
        $this->client->submitForm('Enregistrer', [
            'mot_de_passe[actuel]' => $actuel,
            'mot_de_passe[nouveau][first]' => $nouveau,
            'mot_de_passe[nouveau][second]' => $confirmation ?? $nouveau,
        ]);
    }

    private function connecter(string $motDePasse): bool
    {
        $this->client->request('GET', '/admin/connexion');
        $this->client->submitForm('Se connecter', ['email' => 'admin@example.com', 'motdepasse' => $motDePasse]);
        $this->client->request('GET', '/admin');

        return $this->client->getResponse()->isSuccessful();
    }

    private function motDePasseEst(string $motDePasse): bool
    {
        $this->em->clear();
        $compte = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'admin@example.com']);

        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($compte, $motDePasse);
    }
}
