<?php

namespace App\Tests\Controller;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Service\CodesPointage;
use App\Service\Conges;
use App\Service\GestionTickets;
use App\Service\JoursOuvres;
use App\Service\Planning;
use App\Service\Pointages;
use App\Service\RelevesMensuels;
use App\Service\ValidationsSemaine;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Relevé du comptable, absences au planning, fiche du salarié et tableau de bord. Mois passé fixe : septembre 2025. */
class SuiviEquipeTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Intervenant $nora;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->nora = $this->intervenant($this->em, 'Nora')->setCongesDepuis(new \DateTimeImmutable('2025-09-01'))->setCongesPrecedents(20);
        $this->nora->setCodePointage(static::getContainer()->get(CodesPointage::class)->hacher('4731'));
        $this->em->flush();
    }

    public function testUneAbsenceSeCompteUneSeuleFoisSurDeuxMois(): void
    {
        $conges = static::getContainer()->get(Conges::class);
        [$sept, $oct, $nov] = array_map(static fn (string $m) => new \DateTimeImmutable("$m-01"), ['2025-09', '2025-10', '2025-11']);

        foreach ([['2025-09-22', '2025-10-03'], ['2025-09-29', '2025-10-04'], ['2025-09-30', '2025-10-01']] as [$debut, $fin]) {
            $demande = (new DemandeConge())->setIntervenant($this->nora)->setDebut(new \DateTimeImmutable($debut))->setFin(new \DateTimeImmutable($fin));
            $parties = array_filter([$conges->partie($demande, $sept, $oct), $conges->partie($demande, $oct, $nov)]);
            $this->assertSame($conges->joursDe($demande), array_sum(array_map($conges->joursDe(...), $parties)), "$debut $fin");
        }

        // Un mois qui se termine un vendredi : le samedi compté avec lui n'est pas repris le mois suivant
        $demande->setDebut(new \DateTimeImmutable('2025-10-27'))->setFin(new \DateTimeImmutable('2025-11-07'));
        $this->assertSame($conges->joursDe($demande), $conges->joursDe($conges->partie($demande, $oct, $nov)) + $conges->joursDe($conges->partie($demande, $nov, $nov->modify('+1 month'))));
    }

    public function testLeReleveDuMois(): void
    {
        // Semaine du 1er : 5 jours de 8 h, soit 5 h au-delà. Semaine du 29 : elle se termine en octobre
        foreach (['01', '02', '03', '04', '05', '29'] as $jour) {
            $this->journee("2025-09-$jour");
        }

        $this->absence(DemandeConge::CONGES_PAYES, '2025-09-08', '2025-09-12');
        $this->absence(DemandeConge::MALADIE, '2025-09-30', '2025-10-02');
        $this->absence(DemandeConge::CONGES_PAYES, '2025-10-13', '2025-10-17');
        $releves = static::getContainer()->get(RelevesMensuels::class);
        $septembre = new \DateTimeImmutable('2025-09-01');

        $releve = $releves->pour($septembre);
        $ligne = $releve['lignes'][0];
        $this->assertSame([6 * 480, 6, 300, 0], [$ligne['minutes'], $ligne['jours_travailles'], $ligne['au_dela'], $ligne['repos_credite']]);
        $this->assertSame(['conges_payes' => 6, 'maladie' => 1], $ligne['jours_absence']);
        // 20 + 2,5 acquis - 6 pris : les congés d'octobre ne comptent pas encore. Un jour de maladie donne un peu moins de droits
        $this->assertEqualsWithDelta(16.48, $ligne['solde'], 0.01);
        $this->assertSame(["Nora : la semaine du lundi 1 septembre n'est pas validée."], array_column($releve['a_verifier'], 'texte'));
        $this->assertStringContainsString('Relevé provisoire', $releves->pagePdf($septembre));

        static::getContainer()->get(ValidationsSemaine::class)->validerParLAdmin($this->nora, $septembre, 'Test');
        $releve = $releves->pour($septembre);
        $this->assertSame([375, 375, []], [$releve['lignes'][0]['repos_credite'], $releve['lignes'][0]['repos'], $releve['a_verifier']]);

        // Octobre reprend la semaine à cheval
        $octobre = $releves->pour(new \DateTimeImmutable('2025-10-01'))['lignes'][0];
        $this->assertSame([0, 480], [$octobre['minutes'], $octobre['semaines'][0]['minutes']]);

        $this->connecter();
        $this->client->request('GET', '/admin/heures/comptable?mois=2025-09');
        $this->assertSelectorTextContains('main', '48 h 00');
        $this->client->request('GET', '/admin/heures/comptable/2025-09.pdf');
        $this->assertStringStartsWith('%PDF', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/admin/heures/comptable/2025-09.csv');
        $this->assertStringContainsString('09/2025;Nora;48,00;151,67;6;5,00;6,25;6;0;0;0;1;0;', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/admin/heures/comptable/2025-09-detail.csv');
        $this->assertStringContainsString('01/09/2025;Nora;08:00;17:00;1,00;8,00;', $this->client->getResponse()->getContent());
        $this->assertStringContainsString('08/09/2025;Nora;;;0,00;0,00;"Congés payés"', $this->client->getResponse()->getContent());

        foreach (['2025-13.pdf', (date('Y') + 1).'-12.pdf'] as $mois) {
            $this->client->request('GET', '/admin/heures/comptable/'.$mois);
            $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testUnSalarieAbsentNEstPasPropose(): void
    {
        $lundi = new \DateTimeImmutable('monday next week 09:00');

        while (array_any(range(0, 4), static fn (int $j) => !static::getContainer()->get(JoursOuvres::class)->estOuvre($lundi->modify("+$j days")))) {
            $lundi = $lundi->modify('+7 days');
        }

        $ticket = $this->ticket($this->em);
        static::getContainer()->get(GestionTickets::class)->planifier($ticket, $this->nora, $lundi, 60, 'Test');
        $this->absence(DemandeConge::MALADIE, $lundi->format('Y-m-d'), $lundi->modify('+4 days')->format('Y-m-d'));
        $planning = static::getContainer()->get(Planning::class);
        $this->assertNotNull($planning->absence($this->nora, $lundi, 60));
        $this->assertNull($planning->absence($this->nora, $lundi->modify('+7 days'), 60));
        // Une intervention si longue ne tient qu'après l'absence, ou avant s'il reste assez de jours
        $creneau = $planning->premierCreneau([[$this->nora]], 4800);
        $this->assertNull($planning->absence($this->nora, $creneau->debut, 4800));

        $this->connecter();
        $autre = $this->ticket($this->em, 'Goéland');
        $this->client->request('GET', '/admin/tickets/'.$autre->getId().'/disponibilites?heures=1&debut='.$lundi->format('Y-m-d\TH:i'));
        $this->assertSelectorTextContains('.pris', 'Absent');
        $page = $this->client->request('GET', '/admin/tickets/'.$autre->getId());
        $champ = static fn (string $nom) => "planification[$nom]";
        $form = $page->selectButton('Attribuer et planifier')->form([$champ('heures') => '1', $champ('debut') => $lundi->format('Y-m-d\TH:i')]);
        $form['planification[intervenants]'][0]->tick();
        $this->client->submit($form);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('main', 'Absence de Nora du');

        $this->client->request('GET', '/admin/planning?semaine='.$lundi->format('Y-m-d'));
        $this->assertCount(5, $this->client->getCrawler()->filter('.bloc-absent'));
        $this->assertSelectorTextContains('.a-deplacer', 'À déplacer');
        $this->assertSelectorTextNotContains('.planning', 'Maladie');
        $this->client->request('GET', '/admin/planning/mois?mois='.$lundi->format('Y-m'));
        $this->assertSelectorTextContains('.bloc-absent', 'Absent : Nora');
        $this->client->request('GET', '/admin');
        $this->assertSelectorTextContains('.a-traiter', 'Jecrhys : intervention prévue');
    }

    public function testLeTableauDeBordMontreLEtatDeLEquipe(): void
    {
        $this->connecter();
        $pointages = static::getContainer()->get(Pointages::class);
        $lundi = new \DateTimeImmutable('monday last week');
        $pointages->enregistrer($this->nora, Pointage::ARRIVEE, 'Nora', 'oubli', $lundi->setTime(8, 0));
        $pointages->enregistrer($this->nora, Pointage::ARRIVEE, 'Nora', 'jour', new \DateTimeImmutable('today'));

        $this->client->request('GET', '/admin');
        $this->assertSelectorTextContains('.presence-present', 'Au travail depuis 0 h');
        $this->assertSelectorTextContains('.a-traiter', 'Semaine de Nora');
        $this->assertSelectorTextContains('main', 'Départ non pointé');

        static::getContainer()->get(ValidationsSemaine::class)->validerParLAdmin($this->nora, $lundi->setTime(0, 0), 'Test');
        $this->client->request('GET', '/admin');
        $this->assertSelectorTextNotContains('main', 'Départ non pointé');

        $this->client->clickLink('Nora');
        $this->assertSelectorTextContains('h1', 'Nora');
        $this->assertSelectorTextContains('.chiffres', 'Congés restants');
        $this->client->request('GET', $this->client->getRequest()->getPathInfo().'?lundi='.$lundi->format('Y-m-d'));
        $this->assertSelectorTextContains('.tableau-heures', 'Non pointé');
        $this->client->clickLink('Modifier');
        $this->assertResponseIsSuccessful();
    }

    public function testChacunNeVoitQueSonEspace(): void
    {
        $mikel = $this->intervenant($this->em, 'Mikel')->setCodePointage($this->nora->getCodePointage());
        $this->em->flush();
        $this->absence(DemandeConge::CONGES_PAYES, '2099-01-05', '2099-01-09');
        $this->client->request('GET', "/atelier/pointage/{$this->nora->getId()}/moi");
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/atelier/pointage/activer/secret-de-test-tablette');
        $this->client->request('POST', "/atelier/pointage/{$this->nora->getId()}/verifier", ['code' => '4731']);
        $this->client->followRedirect();
        $this->client->click($this->client->getCrawler()->filter('.menu-tablette a')->last()->link());
        $this->assertSelectorTextContains('main', 'Du lundi 5 janvier au vendredi 9 janvier');
        $this->client->clickLink('Précédente');
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', "/atelier/pointage/{$mikel->getId()}/moi");
        $this->assertResponseRedirects("/atelier/pointage/{$mikel->getId()}");
    }

    private function journee(string $jour): void
    {
        $pointages = static::getContainer()->get(Pointages::class);

        foreach ([Pointage::ARRIVEE => '08:00', Pointage::PAUSE_DEBUT => '12:00', Pointage::PAUSE_FIN => '13:00', Pointage::DEPART => '17:00'] as $type => $heure) {
            $pointages->enregistrer($this->nora, $type, 'Nora', "$jour-$type", new \DateTimeImmutable("$jour $heure"));
        }
    }

    private function absence(string $type, string $debut, string $fin): void
    {
        $demande = (new DemandeConge())->setIntervenant($this->nora)->setType($type)->setDebut(new \DateTimeImmutable($debut))->setFin(new \DateTimeImmutable($fin));
        static::getContainer()->get(Conges::class)->decider($demande, DemandeConge::ACCEPTEE, 'Test');
    }

    private function connecter(): void
    {
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
    }
}
