<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class ConnexionTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testLesPagesDeGestionSontFermeesSansConnexion(): void
    {
        foreach (['/admin', '/admin/bateaux', '/admin/equipe', '/admin/tickets', '/atelier'] as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertResponseRedirects('http://localhost/admin/connexion', null, $adresse);
        }
    }

    public function testUnCompteAtelierNAccedePasALAdmin(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ATELIER'));
        $this->client->request('GET', '/admin');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testLeMotDePasseNEstPasStockeEnClair(): void
    {
        $compte = $this->compte('chiffre@example.com', 'MotDePasseTest.2026');

        $this->assertNotSame('MotDePasseTest.2026', $compte->getPassword());
        $this->assertStringNotContainsString('MotDePasseTest', (string) $compte->getPassword());
    }

    public function testCinqErreursPuisBlocage(): void
    {
        $this->compte('blocage@example.com', 'MotDePasseTest.2026');

        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->assertStringContainsString(
                'Identifiants invalides',
                $this->essayer('blocage@example.com', 'mauvais'),
                "essai $essai",
            );
        }

        $this->assertStringContainsString('Trop de tentatives', $this->essayer('blocage@example.com', 'mauvais'));
        // Le blocage tient même avec le bon mot de passe : un robot qui finit par le trouver reste dehors
        $this->assertStringContainsString('Trop de tentatives', $this->essayer('blocage@example.com', 'MotDePasseTest.2026'));
    }

    public function testLeBonMotDePasseOuvreLAdmin(): void
    {
        $this->compte('admin@example.com', 'MotDePasseTest.2026');
        $this->essayer('admin@example.com', 'MotDePasseTest.2026');

        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    private function compte(string $email, string $motDePasse, string $role = 'ROLE_ADMIN'): Utilisateur
    {
        $compte = (new Utilisateur())->setEmail($email)->setPrenomNom('Compte test')->setRoles([$role]);
        $compte->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, $motDePasse));
        $this->em->persist($compte);
        $this->em->flush();

        return $compte;
    }

    /** @return string Le texte de la page obtenue après l'envoi du formulaire. */
    private function essayer(string $email, string $motDePasse): string
    {
        $formulaire = $this->client->request('GET', '/admin/connexion')->selectButton('Se connecter')->form();
        $this->client->submit($formulaire, ['email' => $email, 'motdepasse' => $motDePasse]);

        return $this->client->followRedirect()->text();
    }
}
