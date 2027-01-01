<?php

namespace App\Tests\Controller;

use App\Entity\Ticket;
use App\Service\GestionTickets;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AttentePiecesTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
    }

    public function testUnTicketCreeSansLesPiecesResteDeCote(): void
    {
        $this->intervenant($this->em, 'Nora', ['mecanique']);
        $this->client->request('GET', '/admin/tickets/nouveau');
        $this->client->submitForm('Enregistrer', [
            'ticket[bateauNom]' => 'Jecrhys', 'ticket[place]' => 'I49', 'ticket[type]' => 'mecanique', 'ticket[description]' => 'Le moteur cale.',
            'ticket[nom]' => 'Fictif', 'ticket[piecesAttendues]' => 'Turbine',
        ]);
        $this->client->followRedirect();
        $ticket = $this->seul();
        $this->assertSame(Ticket::STATUT_ATTENTE_PIECES, $ticket->getStatut());
        $this->assertSelectorNotExists('[name="planification[heures]"]');

        $this->client->request('GET', '/admin');
        $this->assertSelectorTextContains('.colonnes', 'Attend : Turbine');
        $this->assertSelectorTextContains('.colonnes', 'Aucun ticket en attente.');
        $this->client->request('GET', '/admin/planning');
        $this->assertSelectorTextNotContains('main', 'Jecrhys');
        $this->client->request('GET', '/suivi/'.$ticket->getJeton());
        $this->assertSelectorTextContains('.chapeau', 'attend des pièces');
        $this->assertSelectorTextNotContains('main', 'Turbine');

        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Corriger la liste', ['pieces' => 'Turbine et joint']);
        $this->client->followRedirect();
        $this->client->submitForm('Les pièces sont arrivées');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.historique', 'Pièces arrivées : Turbine et joint');
        $this->assertSelectorExists('[name="planification[heures]"]');
        $this->assertSame(Ticket::STATUT_NOUVEAU, $this->seul()->getStatut());
        $this->assertNull($this->seul()->getPiecesAttendues());
    }

    public function testUnTicketDejaAttribueQuitteLaTablette(): void
    {
        $nora = $this->intervenant($this->em, 'Nora', ['mecanique']);
        $ticket = $this->ticket($this->em);
        static::getContainer()->get(GestionTickets::class)->planifier($ticket, $nora, new \DateTimeImmutable('next monday 09:00'), 60, 'Test');
        $taches = '/atelier/'.$nora->getId();
        $this->client->request('GET', $taches);
        $this->assertSelectorTextContains('main', 'Jecrhys');

        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Mettre de côté', ['pieces' => 'Courroie']);
        $this->assertSame([], $this->seul()->getIntervenants());
        $this->assertNull($this->seul()->getDebutPrevu());
        $this->client->request('GET', $taches);
        $this->assertSelectorTextNotContains('main', 'Jecrhys');
    }

    public function testSansPieceIndiqueeRienNeChange(): void
    {
        $ticket = $this->ticket($this->em);
        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Mettre de côté', ['pieces' => '  ']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'Indiquez les pièces attendues.');
        $this->assertSame(Ticket::STATUT_NOUVEAU, $this->seul()->getStatut());
    }

    private function seul(): Ticket
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Ticket::class)->findAll()[0];
    }
}
