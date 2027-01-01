<?php

namespace App\Tests\Controller;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use App\Repository\TicketRepository;
use App\Service\GestionTickets;
use App\Service\Interventions;
use App\Service\Navires;
use App\Service\Planning;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Un ticket confié à plusieurs personnes : chacune indique son temps, la dernière termine le ticket. */
class TicketAPlusieursTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Intervenant $mikel;
    private Intervenant $nora;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        $this->mikel = $this->intervenant($this->em, 'Mikel');
        $this->nora = $this->intervenant($this->em, 'Nora');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
    }

    public function testChacunIndiqueSonTemps(): void
    {
        $id = $this->ticket($this->em)->getId();
        $this->client->request('GET', "/admin/tickets/$id");
        $this->client->submitForm('Attribuer et planifier', [
            'planification[heures]' => '2', 'planification[debut]' => '2027-01-05T09:00',
            'planification[intervenants]' => [(string) $this->mikel->getId(), (string) $this->nora->getId()],
        ]);
        $this->assertStringContainsString('Attribué à Mikel et Nora', $this->client->followRedirect()->text());

        // Le ticket est chez les deux, au même moment
        $grille = static::getContainer()->get(Planning::class)->semaine(new \DateTimeImmutable('2027-01-04'));
        $this->assertCount(1, $grille[$this->mikel->getId()]['2027-01-05']);
        $this->assertCount(1, $grille[$this->nora->getId()]['2027-01-05']);
        $page = $this->client->request('GET', '/admin/planning/mois?mois=2027-01');
        $this->assertCount(1, $page->filter('.bloc'));
        $this->assertStringContainsString('Mikel et Nora', $page->filter('.bloc')->text());

        $this->client->request('GET', '/atelier/'.$this->nora->getId());
        $this->assertSelectorTextContains('main', 'Avec Mikel');

        // Mikel finit sans avoir démarré : le ticket reste ouvert pour Nora
        $this->finir($this->mikel, $id, 180);
        $this->assertSelectorTextContains('.confirmation', 'Pas encore fini : Nora');
        $ticket = $this->relire($id);
        $this->assertSame([Ticket::STATUT_EN_COURS, null], [$ticket->getStatut(), $ticket->getDureeReelle()]);
        $this->assertSame([0, 1], [$this->ouverts($this->mikel), $this->ouverts($this->nora)]);
        $this->client->request('GET', '/atelier/'.$this->mikel->getId());
        $this->assertSelectorTextContains('.taches a', 'Fini pour toi');
        $page = $this->client->request('GET', $this->page($this->mikel, $id));
        $this->assertStringNotContainsString('Stand-by', $page->filter('.choix')->text());

        // Il se ravise, puis complète son temps
        $this->client->submitForm("Je n'ai pas fini");
        $this->assertSame(1, $this->ouverts($this->mikel));
        $this->client->request('GET', $this->page($this->mikel, $id).'/temps');
        $this->assertInputValueSame('minutes', '180');
        $this->finir($this->mikel, $id, 210);

        // Nora finit la dernière
        $this->finir($this->nora, $id, 90);
        $this->assertSelectorTextContains('.confirmation', 'terminé en 5 h');
        $ticket = $this->relire($id);
        $this->assertSame([Ticket::STATUT_TERMINE, 300], [$ticket->getStatut(), $ticket->getDureeReelle()]);
        $this->assertSame(300, static::getContainer()->get(TicketRepository::class)->heuresParBateau()[0]['minutes']);

        // Son erreur ne rouvre que sa part
        $this->client->submitForm('Je me suis trompé');
        $ticket = $this->relire($id);
        $this->assertSame([Ticket::STATUT_EN_COURS, 'Nora'], [$ticket->getStatut(), $ticket->getEquipe(true)]);
    }

    public function testLAdminTermineEtCorrigePersonneParPersonne(): void
    {
        $id = $this->planifie()->getId();
        $mikel = 'temps['.$this->mikel->getId().']';
        $nora = 'temps['.$this->nora->getId().']';

        $this->client->request('GET', "/admin/tickets/$id");
        $this->client->submitForm('Marquer comme terminé', [$mikel => '3', $nora => '']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Indiquez le temps de chaque personne');
        $this->assertSame(Ticket::STATUT_PLANIFIE, $this->relire($id)->getStatut());

        $this->client->submitForm('Marquer comme terminé', [$mikel => '3', $nora => '0']);
        $this->client->followRedirect();
        $this->client->submitForm('Corriger le temps', [$mikel => '3', $nora => '1.5']);
        $this->assertStringContainsString('4 h 30 (Mikel 3 h, Nora 1 h 30)', $this->client->followRedirect()->text());
        $this->assertSame(270, $this->relire($id)->getDureeReelle());

        // L'intervention reprend les deux personnes, et le total ne se change pas à cet endroit
        $ticket = $this->relire($id);
        static::getContainer()->get(Navires::class)->creer($navire = (new Navire())->setNom('Mouette'), (new Proprietaire())->setNom('Alix Fictif'), 'Test');
        $ticket->setNavire($navire);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->assertCount(2, static::getContainer()->get(Interventions::class)->preparer($ticket)->getIntervenants());
        $page = $this->client->request('GET', "/admin/tickets/$id");
        $page = $this->client->click($page->selectLink('Compléter et valider')->link());
        $this->assertCount(1, $page->filter('input[name="intervention[heures]"][disabled]'));
        $this->client->submitForm('Valider');
        $this->assertResponseRedirects();
        $this->assertSame(270, $this->relire($id)->getDureeReelle());
    }

    public function testUnePersonneRetireeGardeSesHeures(): void
    {
        $ticket = $this->planifie();
        $gestion = static::getContainer()->get(GestionTickets::class);
        $paul = $this->intervenant($this->em, 'Paul');

        $gestion->finir($ticket, $this->mikel, 60, 'Mikel');
        $gestion->bloquer($ticket, 'piece', 'Nora');
        $gestion->planifier($ticket, [$paul], new \DateTimeImmutable('2027-01-06 09:00'), 60, 'Test');
        $this->assertSame(['Mikel et Paul', 'Paul'], [$ticket->getEquipe(), $ticket->getEquipe(true)]);

        $gestion->finir($ticket, $paul, 30, 'Paul');
        $this->assertSame([Ticket::STATUT_TERMINE, 90], [$ticket->getStatut(), $ticket->getDureeReelle()]);

        $this->client->request('GET', $this->page($this->nora, $ticket->getId()));
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnTicketEnCoursChangeDePersonneEtDeDate(): void
    {
        $id = $this->enCours()->getId();
        $this->client->request('GET', "/admin/tickets/$id");
        $passe = 'passe['.$this->mikel->getId().']';

        $form = $this->client->getCrawler()->selectButton('Attribuer et planifier')->form();
        $form['planification[intervenants][0]']->untick();
        $form['planification[intervenants][1]']->tick();
        $form['planification[debut]'] = '2027-01-07T10:00';
        $form[$passe] = '-2';
        $this->client->submit($form);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.carte', 'Le temps déjà passé');

        // Mikel a travaillé une heure et demie : ses heures restent et le ticket est toujours en cours
        $form[$passe] = '1.5';
        $this->client->submit($form);
        $this->assertStringContainsString('Mikel y a passé 1 h 30', $this->client->followRedirect()->filter('.historique')->text());
        $ticket = $this->relire($id);
        $this->assertSame([Ticket::STATUT_EN_COURS, 'Nora', '2027-01-07 10:00'], $this->etat($ticket));
        $this->assertSame([0, 1], [$this->ouverts($this->mikel), $this->ouverts($this->nora)]);

        $this->finir($this->nora, $id, 30);
        $this->assertSame([Ticket::STATUT_TERMINE, 120], [$this->relire($id)->getStatut(), $this->relire($id)->getDureeReelle()]);
    }

    public function testGlisserUnTicketSurLePlanning(): void
    {
        $id = $this->planifie()->getId();
        $mikel = (string) $this->mikel->getId();
        $nora = (string) $this->nora->getId();
        $paul = $this->intervenant($this->em, 'Paul');

        $page = $this->client->request('GET', '/admin/planning?semaine=2027-01-04');
        $this->assertCount(2, $page->filter('td[data-jour="2027-01-05"] [data-deplacer]'));

        $this->glisser($id, '2027-01-07', $mikel, $nora);
        $this->assertResponseRedirects('/admin/planning?semaine=2027-01-04');
        $this->assertSame([Ticket::STATUT_PLANIFIE, 'Mikel et Nora', '2027-01-07 09:00'], $this->etat($this->relire($id)), 'sur une collègue déjà prévue, seul le jour change');

        $this->glisser($id, '2027-01-07', $mikel, (string) $paul->getId());
        $this->assertSame([Ticket::STATUT_PLANIFIE, 'Nora et Paul', '2027-01-07 09:00'], $this->etat($this->relire($id)));

        // Un ticket à planifier, posé chez Paul déjà pris de 9 h à 11 h, prend la première heure libre
        $ondine = $this->ticket($this->em = static::getContainer()->get(EntityManagerInterface::class), 'Ondine')->getId();
        $this->glisser($ondine, '2027-01-07', '', (string) $paul->getId());
        $this->assertSame([Ticket::STATUT_PLANIFIE, 'Paul', '2027-01-07 11:00'], $this->etat($this->relire($ondine)));
        $this->glisser($id, '2027-01-12', vue: ['mois' => '2027-01']);
        $this->assertResponseRedirects('/admin/planning/mois?mois=2027-01');
        $this->assertSame([Ticket::STATUT_PLANIFIE, 'Nora et Paul', '2027-01-12 09:00'], $this->etat($this->relire($id)));
    }

    public function testUnDepotImpossibleNeChangeRien(): void
    {
        $id = $this->planifie()->getId();
        $paul = $this->intervenant($this->em, 'Paul');
        $this->em->persist((new DemandeConge())->setIntervenant($paul)->setType(DemandeConge::CONGES_PAYES)
            ->setDebut(new \DateTimeImmutable('2027-01-07'))->setFin(new \DateTimeImmutable('2027-01-07'))->decider(DemandeConge::ACCEPTEE, 'Test', new \DateTimeImmutable()));
        $this->em->flush();
        $avant = [Ticket::STATUT_PLANIFIE, 'Mikel et Nora', '2027-01-05 09:00'];

        foreach ([['2027-01-07', (string) $paul->getId(), 'pas assez de temps libre pour Nora et Paul'], ['2027-05-06', '', 'est férié'], ['2027-01-06', '999', 'ne fait plus partie'], ['faux', '', 'ne peut pas être déplacé']] as [$jour, $vers, $message]) {
            $this->glisser($id, $jour, (string) $this->mikel->getId(), $vers);
            $this->client->followRedirect();
            $this->assertSelectorTextContains('.message-erreur', $message);
            $this->assertSame($avant, $this->etat($this->relire($id)));
        }
    }

    public function testGlisserUnTicketCommenceDemandeLeTempsPasse(): void
    {
        $id = $this->enCours()->getId();
        $mikel = (string) $this->mikel->getId();

        $this->glisser($id, '2027-01-06', $mikel, $mikel);
        $this->assertSame([Ticket::STATUT_EN_COURS, 'Mikel', '2027-01-06 09:00'], $this->etat($this->relire($id)));

        $this->glisser($id, '2027-01-07', $mikel, (string) $this->nora->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-info', 'Indiquez le temps passé par Mikel');
        $this->assertSame([Ticket::STATUT_EN_COURS, 'Mikel', '2027-01-06 09:00'], $this->etat($this->relire($id)), 'rien ne change avant la validation');

        $this->client->submitForm('Attribuer et planifier', ["passe[$mikel]" => '2']);
        $this->assertSame([Ticket::STATUT_EN_COURS, 'Nora', '2027-01-07 09:00'], $this->etat($this->relire($id)));
    }

    private function enCours(): Ticket
    {
        $ticket = $this->ticket($this->em);
        $gestion = static::getContainer()->get(GestionTickets::class);
        $gestion->planifier($ticket, [$this->mikel], new \DateTimeImmutable('2027-01-05 09:00'), 120, 'Test');
        $gestion->demarrer($ticket, 'Mikel');

        return $ticket;
    }

    /** @param array<string, string> $vue */
    private function glisser(int $ticket, string $jour, string $de = '', string $vers = '', array $vue = ['semaine' => '2027-01-04']): void
    {
        $page = $this->client->request('GET', '/admin/planning?semaine=2027-01-04');
        $jeton = $page->filter('form[data-planning-target] input[name="_token"]')->attr('value');
        $this->client->request('POST', "/admin/planning/deplacer/$ticket", ['jour' => $jour, 'de' => $de, 'vers' => $vers, '_token' => $jeton] + $vue, server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /** @return array{string, string, string} */
    private function etat(Ticket $ticket): array
    {
        return [$ticket->getStatut(), $ticket->getEquipe(true), $ticket->getDebutPrevu()->format('Y-m-d H:i')];
    }

    public function testLePlanningSignaleCeluiQuiEstPris(): void
    {
        $this->planifie();
        $id = $this->ticket($this->em, 'Ondine')->getId();
        $paul = $this->intervenant($this->em, 'Paul');
        $this->client->request('GET', "/admin/tickets/$id");
        $this->client->submitForm('Attribuer et planifier', [
            'planification[heures]' => '1', 'planification[debut]' => '2027-01-05T09:00',
            'planification[intervenants]' => [1 => (string) $this->nora->getId(), 2 => (string) $paul->getId()],
        ]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.carte', 'Nora est déjà pris');
        $this->assertSelectorTextNotContains('.carte', 'Paul est déjà pris');
    }

    private function planifie(): Ticket
    {
        $ticket = $this->ticket($this->em);
        static::getContainer()->get(GestionTickets::class)->planifier($ticket, [$this->mikel, $this->nora], new \DateTimeImmutable('2027-01-05 09:00'), 120, 'Test');

        return $ticket;
    }

    private function finir(Intervenant $intervenant, int $ticket, int $minutes): void
    {
        $this->client->request('GET', $this->page($intervenant, $ticket).'/temps');
        $this->client->submitForm('Valider', ['minutes' => (string) $minutes]);
        $this->client->followRedirect();
    }

    private function page(Intervenant $intervenant, int $ticket): string
    {
        return "/atelier/{$intervenant->getId()}/tickets/$ticket";
    }

    private function ouverts(Intervenant $intervenant): int
    {
        return static::getContainer()->get(TicketRepository::class)->nombreOuvertsPour($intervenant);
    }

    private function relire(int $id): Ticket
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Ticket::class, $id);
    }
}
