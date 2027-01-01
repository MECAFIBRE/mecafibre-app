<?php

namespace App\Tests\Controller;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\Ticket;
use App\Service\CodesPointage;
use App\Service\Conges;
use App\Service\GestionTickets;
use App\Service\JoursOuvres;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Une seule entrée sur la tablette : le prénom, le code, puis pointage, tickets ou congés. */
class TabletteTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const CODE = '4731';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Intervenant $mikel;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->mikel = $this->salarie('Mikel');
    }

    public function testLeMenuMeneAuxTroisRubriques(): void
    {
        $ticket = $this->ticketPour($this->mikel);
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('today'))->setCongesPrecedents(12.5);
        $this->em->flush();
        $this->sIdentifier($this->mikel);

        $menu = $this->client->getCrawler();
        $this->assertSelectorTextContains('.menu-tablette', '1 en cours');
        $this->assertSelectorTextContains('.menu-tablette', 'Il vous reste 12,5 jours');

        foreach (['Pointage' => 'Travaillé aujourd\'hui', 'Mes tickets' => 'Jecrhys', 'Mes congés' => '12,5 jours'] as $rubrique => $attendu) {
            $this->client->click($menu->filter('.menu-tablette a')->reduce(static fn ($a) => str_contains($a->text(), $rubrique))->link());
            $this->assertResponseIsSuccessful($rubrique);
            $this->assertSelectorTextContains('main', $attendu);
        }

        // Sans compte : le ticket se traite depuis la tablette seule
        $this->client->request('GET', "/atelier/{$this->mikel->getId()}/tickets/{$ticket->getId()}");
        $this->client->submit($this->client->getCrawler()->filter('form[action$="/demarrer"]')->form());
        $this->assertSame(Ticket::STATUT_EN_COURS, static::getContainer()->get(EntityManagerInterface::class)->find(Ticket::class, $ticket->getId())->getStatut());
    }

    public function testUnAdminActiveLaTablette(): void
    {
        // Appareil inconnu : l'adresse courte mène à la connexion, puis à la page Équipe
        $this->client->request('GET', '/pointage');
        $this->assertResponseRedirects('/atelier/tablette');
        $this->client->followRedirect();
        $this->assertResponseRedirects('/admin/connexion');

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/atelier/tablette');
        $this->assertResponseRedirects('/admin/equipe');
        $this->client->followRedirect();
        $this->client->submitForm('Activer cette tablette');
        $this->assertResponseRedirects('/atelier/pointage');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Mikel');

        // Le compte admin ne reste pas ouvert sur la tablette
        $this->client->request('GET', '/admin/equipe');
        $this->assertResponseRedirects('/admin/connexion');
        $this->client->request('GET', '/atelier/tablette');
        $this->assertResponseRedirects('/atelier/pointage');
    }

    public function testSeulUnAdminActiveLaTablette(): void
    {
        $this->client->request('POST', '/admin/equipe/tablette');
        $this->assertResponseRedirects('/admin/connexion');

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('POST', '/admin/equipe/tablette', ['_token' => 'faux']);
        $this->assertNull($this->client->getCookieJar()->get('tablette_atelier', '/atelier'));
    }

    public function testDemarrerImprimeLeTicket(): void
    {
        $ticket = $this->ticketPour($this->mikel)->setClientPresent(true)->setUrgent(true);
        $navire = (new Navire())->setNom('Jecrhys')->setConstructeur('Beneteau')->setModele('Antares')->addMoteur((new MoteurNavire())->setMarque('Volvo')->setNumeroSerie('SN-4521')->setHeures(1240));
        $navire->setNotes('Remarque du bureau');
        $this->em->persist($navire);
        $ticket->setNavire($navire);
        $this->em->flush();
        $base = "/atelier/{$this->mikel->getId()}/tickets/{$ticket->getId()}";

        $this->activer();
        $this->client->request('GET', $base.'/impression');
        $this->assertResponseRedirects("/atelier/pointage/{$this->mikel->getId()}");

        $this->sIdentifier($this->mikel);
        $this->client->request('GET', $base);
        $this->client->submit($this->client->getCrawler()->filter('form[action$="/demarrer"]')->form());
        $this->assertResponseRedirects($base.'/impression?imprimer=1');
        $this->client->followRedirect();
        $this->assertSelectorExists('[data-impression-auto-value="true"]');

        foreach (['URGENT', 'Jecrhys', 'I49', 'Mikel', 'Le moteur cale.', 'Beneteau Antares', 'SN-4521', '1240 h', 'Marc Test', '06 39 98 00 00', 'Travaux effectués'] as $attendu) {
            $this->assertSelectorTextContains('.papier', $attendu);
        }

        $this->assertSelectorTextNotContains('.papier', 'Remarque du bureau');

        // La reprise après un stand-by ne réimprime pas, mais le bouton reste disponible
        $this->client->request('GET', $base.'/blocage');
        $this->client->submitForm('Pièce manquante');
        $this->client->request('GET', $base);
        $this->client->submitForm('Je reprends');
        $this->assertResponseRedirects($base);
        $this->client->followRedirect();
        $this->client->clickLink('Imprimer');
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', "/atelier/{$this->intervenant($this->em, 'Externe')->getId()}/tickets/{$ticket->getId()}/impression");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testSansCodeRienNEstVisible(): void
    {
        $nora = $this->salarie('Nora');
        $id = $this->mikel->getId();
        $ticket = $this->ticketPour($this->mikel);
        $pages = ["/atelier/pointage/$id/menu", "/atelier/pointage/$id/actions", "/atelier/pointage/$id/conges", "/atelier/$id", "/atelier/$id/tickets/{$ticket->getId()}"];

        foreach ($pages as $page) {
            $this->client->request('GET', $page);
            str_starts_with($page, '/atelier/pointage') ? $this->assertResponseStatusCodeSame(404, $page) : $this->assertResponseRedirects('/admin/connexion');
        }

        // Le code de Nora n'ouvre rien chez Mikel
        $this->sIdentifier($nora);

        foreach ($pages as $page) {
            $this->client->request('GET', $page);
            $this->assertResponseRedirects("/atelier/pointage/$id", null, $page);
        }

        $this->client->request('POST', "/atelier/pointage/$id/conges/demander", ['type' => 'conges_payes', 'debut' => '2030-01-07', 'fin' => '2030-01-11']);
        $this->assertCount(0, $this->em->getRepository(DemandeConge::class)->findAll());
    }

    public function testRevenirAuxPrenomsFermeLAcces(): void
    {
        $this->sIdentifier($this->mikel);
        $this->client->request('GET', '/atelier');
        $this->assertResponseRedirects('/atelier/pointage');
        $this->client->followRedirect();

        $this->client->request('GET', "/atelier/{$this->mikel->getId()}");
        $this->assertResponseRedirects("/atelier/pointage/{$this->mikel->getId()}");
    }

    public function testUnPrestataireOuvreSesTicketsSansCode(): void
    {
        $prestataire = $this->intervenant($this->em, 'Externe')->setType(Intervenant::TYPE_PRESTATAIRE);
        $this->em->flush();
        $this->activer();

        $this->client->click($this->client->getCrawler()->filter('.visages a')->reduce(static fn ($a) => str_contains($a->text(), 'Externe'))->link());
        $this->assertResponseIsSuccessful();
        $this->client->request('GET', "/atelier/pointage/{$prestataire->getId()}/conges");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUneDemandeEstValideeDansLAdmin(): void
    {
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('today'))->setCongesPrecedents(20);
        $this->em->flush();
        $this->sIdentifier($this->mikel);
        $this->demander();
        $this->assertSelectorTextContains('.message-succes', 'Demande envoyée : 6 jours ouvrables');
        $this->assertSelectorTextContains('.solde-conges', '20 jours');

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/conges');
        $this->assertSelectorTextContains('.declaration', 'Mikel');
        $this->assertSelectorTextContains('[href="/admin/conges"] .pastille', '1');
        $this->client->submitForm('Refuser');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'Indiquez pourquoi');
        $this->client->submitForm('Accepter');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.tableau-heures', '14 jours');

        $this->sIdentifier($this->mikel);
        $this->assertSelectorTextContains('.menu-tablette', 'Une réponse vous attend');
        $this->client->request('GET', "/atelier/pointage/{$this->mikel->getId()}/conges");
        $this->assertSelectorTextContains('.liste-conges', 'Accepté');
        $this->assertSelectorTextContains('.solde-conges', '14 jours');
        $this->client->request('GET', "/atelier/pointage/{$this->mikel->getId()}/menu");
        $this->assertSelectorTextContains('.menu-tablette', 'Il vous reste 14 jours');

        // Une absence annulée par le responsable rend les jours
        $this->client->request('GET', '/admin/conges');
        $this->client->submitForm("Oui, annuler l'absence");
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.tableau-heures', '20 jours');
    }

    public function testLesDemandesImpossiblesSontRefusees(): void
    {
        $this->sIdentifier($this->mikel);
        $this->demander();

        foreach ([
            'existe déjà' => ['debut' => $this->lundi('+2 days'), 'fin' => $this->lundi('+9 days')],
            'doit suivre' => ['debut' => $this->lundi('+20 days'), 'fin' => $this->lundi('+15 days')],
            'déjà passé' => ['debut' => '2026-01-05', 'fin' => '2026-01-09'],
            'ne sont pas travaillés' => ['debut' => $this->lundi('+12 days'), 'fin' => $this->lundi('+13 days')],
            'premier jour' => ['debut' => 'demain', 'fin' => '2030-01-09'],
        ] as $message => $dates) {
            $this->demander($dates);
            $this->assertSelectorTextContains('.message-erreur', $message);
        }

        // Un arrêt ne se demande pas
        $this->client->request('POST', "/atelier/pointage/{$this->mikel->getId()}/conges/demander", ['type' => DemandeConge::MALADIE, 'debut' => $this->lundi('+30 days'), 'fin' => $this->lundi('+31 days'), '_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'type de congé');
        $this->assertCount(1, $this->em->getRepository(DemandeConge::class)->findAll());

        $this->client->submitForm('Retirer');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.liste-conges', 'Annulé');
    }

    public function testLesColleguesVoientSeulementAbsent(): void
    {
        $nora = $this->salarie('Nora');
        $absence = (new DemandeConge())->setIntervenant($nora)->setType(DemandeConge::MALADIE)
            ->setDebut(new \DateTimeImmutable($this->lundi()))->setFin(new \DateTimeImmutable($this->lundi('+4 days')));
        static::getContainer()->get(Conges::class)->decider($absence, DemandeConge::ACCEPTEE, 'Test');

        $this->sIdentifier($this->mikel);
        $texte = $this->client->request('GET', "/atelier/pointage/{$this->mikel->getId()}/conges")->text();
        $this->assertStringContainsString('Nora absent du', $texte);
        $this->assertStringNotContainsStringIgnoringCase('maladie', $texte);

        $this->client->request('POST', "/atelier/pointage/{$this->mikel->getId()}/conges/{$absence->getId()}/retirer", ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseStatusCodeSame(404);

        // Le responsable est prévenu quand deux personnes seraient absentes
        $this->demander();
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/conges');
        $this->assertSelectorTextContains('.declaration', 'Nora est déjà absent du');
    }

    public function testLAdminSaisitUneAbsenceUnSoldeEtLesRegles(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));

        $this->client->request('GET', '/admin/conges/solde/'.$this->mikel->getId());
        $this->client->submitForm('Enregistrer', ['solde_conges[congesDepuis]' => date('Y-m-d'), 'solde_conges[congesPrecedents]' => '8', 'solde_conges[congesEnCours]' => '2,5']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.tableau-heures', '10,5 jours');

        $this->client->request('GET', '/admin/conges/solde/'.$this->mikel->getId());
        $this->client->submitForm('Enregistrer', ['solde_conges[congesDejaPris]' => '3,5']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.tableau-heures', '7 jours');

        $this->client->request('GET', '/admin/conges/absence');
        $saisie = ['absence[intervenant]' => (string) $this->mikel->getId(), 'absence[type]' => DemandeConge::MALADIE, 'absence[debut]' => $this->lundi(), 'absence[fin]' => $this->lundi('+4 days')];
        $this->client->submitForm('Enregistrer', $saisie);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-succes', '5 jours calendaires');
        $this->assertSelectorExists('.calendrier-conges .absent');

        $this->client->request('GET', '/admin/conges/absence');
        $this->client->submitForm('Enregistrer', $saisie);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.carte', 'existe déjà');

        $this->client->request('GET', '/admin/conges/reglages');
        $this->client->submitForm('Enregistrer', ['regles_conges[unite]' => 'ouvres', 'regles_conges[parMois]' => '3']);
        $this->client->followRedirect();
        $this->client->request('GET', '/admin/conges/reglages');
        $this->assertInputValueSame('regles_conges[parMois]', '3,00');
    }

    private function demander(array $dates = []): void
    {
        $this->client->request('GET', "/atelier/pointage/{$this->mikel->getId()}/conges");
        $this->client->submitForm('Envoyer la demande', $dates + ['type' => DemandeConge::CONGES_PAYES, 'debut' => $this->lundi(), 'fin' => $this->lundi('+4 days')]);
        $this->client->followRedirect();
    }

    /** Une semaine complète, sans férié, dans les prochains mois. */
    private function lundi(string $ecart = '+0 days'): string
    {
        $ouvres = new JoursOuvres();
        $lundi = new \DateTimeImmutable('monday next week');

        while (array_filter(range(0, 40), static fn (int $j) => $ouvres->estFerie($lundi->modify("+$j days")))) {
            $lundi = $lundi->modify('+7 days');
        }

        return $lundi->modify($ecart)->format('Y-m-d');
    }

    private function ticketPour(Intervenant $intervenant): Ticket
    {
        $ticket = $this->ticket($this->em);
        static::getContainer()->get(GestionTickets::class)->planifier($ticket, $intervenant, new \DateTimeImmutable('today 09:00'), 60, 'Test');

        return $ticket;
    }

    private function salarie(string $prenom): Intervenant
    {
        $salarie = $this->intervenant($this->em, $prenom)->setCodePointage(static::getContainer()->get(CodesPointage::class)->hacher(self::CODE));
        $this->em->flush();

        return $salarie;
    }

    private function activer(): void
    {
        $this->client->request('GET', '/atelier/pointage/activer/secret-de-test-tablette');
        $this->client->followRedirect();
    }

    private function sIdentifier(Intervenant $salarie): void
    {
        $this->activer();
        $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/verifier", ['code' => self::CODE]);
        $this->client->followRedirect();
    }
}
