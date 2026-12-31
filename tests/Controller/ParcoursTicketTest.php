<?php

namespace App\Tests\Controller;

use App\Entity\Ticket;
use App\Service\GestionTickets;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ParcoursTicketTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
    }

    public function testChaqueCompteResteChezLui(): void
    {
        $this->client->request('GET', '/atelier');
        $this->assertResponseRedirects('/admin/connexion');

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ATELIER'));
        $this->client->request('GET', '/atelier');
        $this->assertResponseIsSuccessful();
        $this->client->request('GET', '/compte');
        $this->assertResponseRedirects('/atelier');

        foreach (['/admin', '/admin/tickets', '/admin/planning', '/admin/equipe'] as $page) {
            $this->client->request('GET', $page);
            $this->assertResponseStatusCodeSame(403, $page);
        }
    }

    public function testLeTableauDeBordMontreLesNouveauxTickets(): void
    {
        $this->ticket($this->em, 'Itsas Lore');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin');

        $this->assertSelectorTextContains('.ligne strong', 'Itsas Lore');
        $this->assertSelectorTextContains('.pastille', '1');
    }

    public function testDeLaDemandeAuTempsPasse(): void
    {
        $sylvain = $this->intervenant($this->em, 'Sylvain', ['mecanique']);
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));

        // L'admin saisit la demande reçue par téléphone
        $this->client->request('GET', '/admin/tickets/nouveau');
        $this->client->submitForm('Enregistrer', [
            'ticket[bateauNom]' => 'Jecrhys', 'ticket[place]' => 'i 49', 'ticket[type]' => 'mecanique', 'ticket[description]' => 'Le moteur cale.',
            'ticket[prenom]' => 'Marc', 'ticket[nom]' => 'Test', 'ticket[telephone]' => '06 39 98 00 00',
        ]);
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy([]);
        $this->assertSame('I49', $ticket->getPlace());
        $id = $ticket->getId();
        $this->client->followRedirect();

        // Sans intervenant, le ticket n'est pas planifié
        $this->client->submitForm('Attribuer et planifier', ['planification[heures]' => '1.5', 'planification[debut]' => '2027-01-05T09:00']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.carte', 'Choisissez au moins une personne.');

        $this->client->submitForm('Attribuer et planifier', ['planification[heures]' => '1.5', 'planification[debut]' => '2027-01-05T09:00', 'planification[intervenants]' => [(string) $sylvain->getId()]]);
        $this->assertResponseRedirects("/admin/tickets/$id");
        $this->assertSame('planifie', $this->relire($id)->getStatut());

        // Sylvain bloque la tâche, la reprend, puis la termine sur la tablette
        $base = "/atelier/{$sylvain->getId()}/tickets/$id";
        $this->client->request('GET', $base.'/blocage');
        $this->client->submitForm('Pièce manquante');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.confirmation', 'pièce manquante');
        $this->assertSame('standby', $this->relire($id)->getStatut());

        $this->client->submitForm('Je me suis trompé');
        $this->assertSame('en_cours', $this->relire($id)->getStatut());

        $this->client->request('GET', $base.'/temps');
        $this->client->submitForm('Valider', ['minutes' => '120']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.confirmation', 'terminé en 2 h');

        $ticket = $this->relire($id);
        $this->assertSame([90, 120], [$ticket->getDureeEstimee(), $ticket->getDureeReelle()]);
        $this->assertSame('Sylvain', $ticket->getEvenements()->first()->getAuteur());
    }

    public function testUnCreneauPrisDemandeConfirmation(): void
    {
        $sylvain = $this->intervenant($this->em, 'Sylvain');
        static::getContainer()->get(GestionTickets::class)->planifier($this->ticket($this->em, 'Ondine'), $sylvain, new \DateTimeImmutable('2027-01-05 09:00'), 120, 'Test');
        $id = $this->ticket($this->em)->getId();
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $saisie = ['planification[heures]' => '1', 'planification[debut]' => '2027-01-05T10:00', 'planification[intervenants]' => [(string) $sylvain->getId()]];

        $this->client->request('GET', "/admin/tickets/$id");
        $this->client->submitForm('Attribuer et planifier', $saisie);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.carte', 'Sylvain est déjà pris mardi 5 janvier de 9 h à 11 h (Ondine)');

        $this->client->submitForm('Attribuer et planifier', $saisie + ['planification[forcer]' => '1']);
        $this->assertResponseRedirects();
    }

    public function testLePlanningDuMois(): void
    {
        $gestion = static::getContainer()->get(GestionTickets::class);
        // Deux journées : le vendredi 29, puis le lundi 1er février après le week-end
        $gestion->planifier($this->ticket($this->em, 'Ondine'), $this->intervenant($this->em, 'Sylvain'), new \DateTimeImmutable('2027-01-29 08:00'), 960, 'Test');
        $gestion->planifier($this->ticket($this->em, 'Itsas Lore'), $this->intervenant($this->em, 'Yohan'), new \DateTimeImmutable('2027-01-05 09:00'), 60, 'Test');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));

        $page = $this->client->request('GET', '/admin/planning/mois?mois=2027-01');
        $this->assertSelectorTextContains('h1', 'Janvier 2027');
        $this->assertSame(['4', '5', '6', '7', '8'], $page->filter('tbody tr')->eq(1)->filter('.numero')->each(static fn ($n) => $n->text()));
        $this->assertStringContainsString('Itsas Lore9 h, Yohan', $page->filter('tbody tr')->eq(1)->filter('td')->eq(1)->text());
        $this->assertCount(2, $page->filter('.bloc'));

        // Février commence le lundi : la suite de l'intervention est dans la première case
        $page = $this->client->clickLink('Suivant');
        $this->assertStringContainsString('Ondine', $page->filter('tbody td')->first()->text());

        // Mai commence un samedi : pas de semaine vide avant
        $page = $this->client->request('GET', '/admin/planning/mois?mois=2027-05');
        $this->assertSame('3', $page->filter('.numero')->first()->text());

        $this->client->clickLink('Semaine');
        $this->assertSelectorTextContains('h1', 'Semaine du 3 mai');
        $this->client->clickLink('Mois');
        $this->assertSelectorTextContains('h1', 'Mai 2027');
    }

    public function testUnIntervenantNeToucheQueSesTickets(): void
    {
        $yohan = $this->intervenant($this->em, 'Yohan');
        $ticket = $this->ticket($this->em);
        static::getContainer()->get(GestionTickets::class)->planifier($ticket, $this->intervenant($this->em, 'Sylvain'), new \DateTimeImmutable('2027-01-05 09:00'), 60, 'Test');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ATELIER'));

        $this->client->request('GET', "/atelier/{$yohan->getId()}/tickets/{$ticket->getId()}");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUneActionSansJetonEstRefusee(): void
    {
        $id = $this->ticket($this->em)->getId();
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('POST', "/admin/tickets/$id/noter", ['texte' => 'Note'], server: ['HTTP_ORIGIN' => 'https://ailleurs.example']);

        $this->assertCount(0, $this->relire($id)->getNotes());
    }

    private function relire(int $id): Ticket
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Ticket::class, $id);
    }
}
