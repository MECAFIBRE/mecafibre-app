<?php

namespace App\Tests\Controller;

use App\Entity\Bateau;
use App\Entity\Demande;
use App\Entity\Ticket;
use App\Service\AnnoncesBateaux;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ContactTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const COORDONNEES = [
        'contact[prenom]' => 'Jean', 'contact[nom]' => 'Etcheverry', 'contact[telephone]' => '06 11 22 33 44', 'contact[email]' => 'jean@example.fr',
        'contact[message]' => 'Le moteur chauffe', 'contact[accord]' => '1',
    ];

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $dossier;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        $this->dossier = static::getContainer()->getParameter('dossier_photos_clients');
        (new Filesystem())->remove($this->dossier);
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testInterventionDevientUnTicketSuiviParLeClient(): void
    {
        $page = $this->client->request('GET', '/contact');
        $this->client->submitForm('Envoyer la demande', self::COORDONNEES);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.intervention', 'Indiquez le nom du bateau.');

        $formulaire = $page->selectButton('Envoyer la demande')->form(self::COORDONNEES + ['contact[bateau]' => 'Jecrhys', 'contact[place]' => 'i 49', 'contact[urgent]' => '1']);
        $this->client->request('POST', '/contact', $formulaire->getPhpValues(), ['contact' => ['photos' => [$this->envoi()]]]);
        $this->assertEmailCount(2);
        [$atelier, $client] = $this->getMailerMessages();
        $this->assertEmailAddressContains($atelier, 'To', 'contact@mecafibre.com');
        $this->assertEmailHeaderSame($atelier, 'Subject', 'URGENT. Intervention : Jecrhys, place I49');
        $this->assertEmailAddressContains($client, 'To', 'jean@example.fr');

        $ticket = $this->unique(Ticket::class);
        $this->assertSame('I49', $ticket->getPlace());
        $this->assertSame(Ticket::STATUT_NOUVEAU, $ticket->getStatut());
        $this->assertCount(1, $ticket->getPhotos());
        $this->assertResponseRedirects('/suivi/'.$ticket->getJeton());
        $this->assertEmailTextBodyContains($client, '/suivi/'.$ticket->getJeton());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('h1', 'Jecrhys');
        $this->assertSelectorTextContains('[aria-current=step]', 'Reçue');
        $this->assertSelectorTextNotContains('main', '06 11 22 33 44');
        $this->client->request('GET', '/suivi/'.str_repeat('0', 32));
        $this->assertResponseStatusCodeSame(404);

        // La photo n'est visible que par l'équipe
        $photo = '/photos-clients/'.$ticket->getPhotos()[0]->getId();
        $this->client->request('GET', $photo);
        $this->assertResponseRedirects();
        $this->client->loginUser($this->utilisateur(static::getContainer()->get(EntityManagerInterface::class), 'ROLE_ATELIER'));
        $this->client->request('GET', $photo);
        $this->assertResponseIsSuccessful();
    }

    public function testDevisDepuisUneAnnonceDevientUneDemande(): void
    {
        static::getContainer()->get(AnnoncesBateaux::class)->enregistrer((new Bateau())->setNom('Vedette')->setType('Vedette')->setAnnee('2016')->setPort('Hendaye')->setPrix(54900));
        $this->client->request('GET', '/bateaux-a-vendre/vedette-2016');
        $this->client->clickLink('Demander une visite');
        $this->assertSelectorTextContains('.concerne', 'Vedette');
        $this->assertStringContainsString('visiter', $this->client->getCrawler()->filter('textarea')->text());
        $page = $this->client->getCrawler()->selectButton('Envoyer la demande')->form(self::COORDONNEES);
        $this->client->request('POST', $page->getUri(), $page->getPhpValues(), ['contact' => ['photos' => [$this->envoi()]]]);
        $this->assertResponseRedirects('/contact/merci');

        $demande = $this->unique(Demande::class);
        $this->assertSame(Demande::TYPE_DEVIS, $demande->getType());
        $this->assertSame('Vedette', $demande->getBateauConcerne()->getNom());

        // La tablette de l'atelier ne voit pas les photos des demandes
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser($this->utilisateur($em, 'ROLE_ATELIER'));
        $this->client->request('GET', '/photos-clients/'.$demande->getPhotos()[0]->getId());
        $this->assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->utilisateur(static::getContainer()->get(EntityManagerInterface::class), 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/demandes');
        $this->assertSelectorTextContains('.pastille', '1');
        $this->client->request('GET', '/admin/demandes/'.$demande->getId());
        $this->client->clickLink('Créer un ticket');
        $this->assertInputValueSame('ticket[nom]', 'Etcheverry');
        $this->client->submitForm('Enregistrer', ['ticket[bateauNom]' => 'Izarra', 'ticket[place]' => 'B12', 'ticket[type]' => 'mecanique']);
        $this->assertSame(Demande::STATUT_TRAITEE, $this->unique(Demande::class)->getStatut());

        $this->client->request('GET', '/admin/demandes/'.$demande->getId());
        $this->client->submitForm('Supprimer la demande');
        $this->assertSame([], glob($this->dossier.'/*'));
    }

    public function testRobotEtEnvoisRepetes(): void
    {
        $saisie = self::COORDONNEES + ['contact[genre]' => 'conseil'];
        $this->client->request('GET', '/contact');
        $this->client->submitForm('Envoyer la demande', $saisie + ['contact[siteWeb]' => 'http://spam.example']);
        $this->assertResponseRedirects('/contact/merci');
        $this->assertSame(0, $this->em->getRepository(Demande::class)->count());

        for ($i = 0; $i < 9; ++$i) {
            $this->client->request('GET', '/contact');
            $this->client->submitForm('Envoyer la demande', $saisie);
        }

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.saisie > ul', '06 72 85 83 60');
        $this->assertSame(8, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Demande::class)->count());
    }

    private function envoi(): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($chemin, base64_decode(self::PNG));

        return new UploadedFile($chemin, 'photo.png', test: true);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function unique(string $classe): object
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository($classe)->findAll()[0];
    }
}
