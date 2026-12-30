<?php

namespace App\Tests\Controller;

use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use App\Entity\VersionIntervention;
use App\Service\GestionTickets;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class InterventionTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->utilisateur($this->viderLaBase(), 'ROLE_ADMIN'));
    }

    public function testUnTicketTermineValideNApparaitQuUneFois(): void
    {
        [$navire, $ticket] = $this->ticketTermine();
        $page = $this->client->request('GET', '/admin/navires');
        $this->assertStringContainsString('Interventions à valider', $page->text());
        $this->assertSame('1 à traiter', $page->filter('nav a[aria-current] .pastille')->text());

        $this->client->request('GET', '/admin/tickets/'.$ticket);
        $page = $this->client->clickLink('Compléter et valider');
        $form = $page->selectButton('Valider')->form();
        $this->assertSame(['mecanique', 'Le moteur cale.', '1.50'], [$form['intervention[type]']->getValue(), $form['intervention[description]']->getValue(), $form['intervention[heures]']->getValue()]);
        $this->assertCount(1, $page->filter('input[type=checkbox][checked]'), 'le salarié du ticket est coché');

        $this->client->submitForm('Valider', ['intervention[description]' => 'Pompe à eau changée.', 'intervention[pieces]' => 'Turbine', 'intervention[heuresMoteur]' => '420', 'intervention[aPrevoir]' => 'Changer la courroie']);
        $this->assertResponseRedirects();

        $page = $this->client->request('GET', '/admin/navires/'.$navire);
        $this->assertCount(1, $page->filter('.chronologie li'));
        $this->assertStringContainsString('Pompe à eau changée.', $page->filter('.chronologie')->text());
        $this->assertStringContainsString('1 h 30', $page->filter('.chronologie')->text());
        $this->assertStringContainsString('Changer la courroie', $page->text());

        // Valider une seconde fois ramène à la même intervention
        $this->client->request('GET', '/admin/navires/interventions/ticket/'.$ticket);
        $this->assertResponseRedirects();
        $this->assertStringNotContainsString('Interventions à valider', $this->client->request('GET', '/admin/navires')->text());

        $this->client->request('GET', '/admin/navires/'.$navire);
        $this->client->submitForm("C'est fait");
        $this->assertStringNotContainsString('Changer la courroie', $this->client->followRedirect()->text());
    }

    public function testUneCorrectionGardeLAncienneVersionEtChangeLeTempsDuTicket(): void
    {
        [, $ticket] = $this->ticketTermine();
        $this->client->request('GET', '/admin/navires/interventions/ticket/'.$ticket);
        $this->client->submitForm('Valider', ['intervention[description]' => 'Première rédaction.']);
        $this->client->followRedirect();

        $this->client->clickLink('Corriger');
        $this->client->submitForm('Enregistrer');
        $this->assertSame(0, $this->nombre(VersionIntervention::class), 'rien de changé, pas de version');

        $this->client->followRedirect();
        $this->client->clickLink('Corriger');
        $this->client->submitForm('Enregistrer', ['intervention[description]' => 'Seconde rédaction.', 'intervention[heures]' => '2']);
        $ancienne = $this->client->followRedirect()->filter('.version')->text();

        $this->assertStringContainsString('Compte test', $ancienne);
        $this->assertStringContainsString('Première rédaction.', $ancienne);
        $this->assertStringContainsString('1 h 30', $ancienne);

        $relu = $this->em()->find(Ticket::class, $ticket);
        $this->assertSame(120, $relu->getDureeReelle());
        $this->assertStringContainsString('Temps passé corrigé', $relu->getEvenements()->first()->getLibelle());
        $total = $this->client->request('GET', '/admin/heures/bateaux')->filter('tfoot')->text();
        $this->assertStringContainsString('2 h 00', $total, 'le temps ne compte qu\'une fois');
    }

    public function testUneInterventionSansTicketCompteDansLesHeures(): void
    {
        $navire = $this->navire()->getId();
        $this->client->request('GET', '/admin/navires/'.$navire);
        $this->client->clickLink('Ajouter une intervention');
        $this->client->submitForm('Enregistrer', ['intervention[type]' => 'carenage', 'intervention[description]' => '', 'intervention[jour]' => '2025-03-04']);
        $this->assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', ['intervention[type]' => 'carenage', 'intervention[description]' => 'Carène grattée.', 'intervention[jour]' => (new \DateTimeImmutable('+2 days'))->format('Y-m-d')]);
        $this->assertResponseStatusCodeSame(422, 'date dans le futur');
        $this->client->submitForm('Enregistrer', ['intervention[type]' => 'carenage', 'intervention[description]' => 'Carène grattée.', 'intervention[jour]' => '2025-03-04', 'intervention[heures]' => '3']);
        $this->assertResponseRedirects();

        $this->assertStringContainsString('3 h 00', $this->client->request('GET', '/admin/heures/bateaux?annee=2025')->filter('tbody')->text());
        $this->assertStringContainsString('Aucune intervention', $this->client->request('GET', '/admin/heures/bateaux?annee=2024')->text());
    }

    public function testLaChronologieSeFiltre(): void
    {
        $navire = $this->navire();
        $em = $this->em();

        foreach ([['2024-05-01', 'mecanique', 'Vidange'], ['2025-05-01', 'carenage', 'Antifouling'], ['2025-06-01', 'mecanique', 'Turbine']] as [$jour, $type, $texte]) {
            $em->persist((new Intervention($navire))->setJour(new \DateTimeImmutable($jour))->setType($type)->setDescription($texte)->signer('Compte test', new \DateTimeImmutable()));
        }

        $em->flush();
        $adresse = '/admin/navires/'.$navire->getId();

        foreach (['' => ['Turbine', 'Antifouling', 'Vidange'], '?type=mecanique' => ['Turbine', 'Vidange'], '?annee=2025' => ['Turbine', 'Antifouling'], '?type=mecanique&annee=2024' => ['Vidange']] as $filtre => $attendu) {
            $trouve = $this->client->request('GET', $adresse.$filtre)->filter('.chronologie li p:first-of-type')->each(static fn ($p) => $p->text());
            $this->assertSame($attendu, $trouve, $filtre);
        }
    }

    public function testSupprimerLeTicketGardeLInterventionEtSonTemps(): void
    {
        [$navire, $ticket] = $this->ticketTermine();
        $this->client->request('GET', '/admin/navires/interventions/ticket/'.$ticket);
        $this->client->submitForm('Valider');
        $this->client->request('GET', '/admin/tickets/'.$ticket);
        $this->client->submitForm('Supprimer le ticket');

        $intervention = $this->em()->getRepository(Intervention::class)->findOneBy([]);
        $this->assertNull($intervention->getTicket());
        $this->assertSame(90, $intervention->getMinutes());

        $this->client->request('GET', '/admin/navires/'.$navire);
        $this->client->submitForm('Supprimer le navire');
        $this->assertSame(0, $this->nombre(Intervention::class));
    }

    public function testUnTicketEcarteResteDansLHistorique(): void
    {
        [$navire, $ticket] = $this->ticketTermine();
        $this->client->request('GET', '/admin/tickets/'.$ticket);
        $this->client->submitForm('Ne plus proposer');

        $this->assertStringNotContainsString('Interventions à valider', $this->client->request('GET', '/admin/navires')->text());
        $this->assertStringContainsString('Ticket '.$ticket, $this->client->request('GET', '/admin/navires/'.$navire)->filter('.chronologie')->text());
    }

    public function testLesPhotosAvantEtApresRestentPrivees(): void
    {
        [, $ticket] = $this->ticketTermine();
        $this->client->request('GET', '/admin/navires/interventions/ticket/'.$ticket);
        $this->client->submitForm('Valider');
        $page = $this->client->followRedirect();
        $image = tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg(imagecreatetruecolor(20, 20), $image);
        $form = $page->selectButton('Envoyer')->eq(1)->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => [new UploadedFile($image, 'apres.jpg', test: true)]]);

        $adresse = $this->client->followRedirect()->filter('.photos img[alt^="Photo après"]')->attr('src');
        $this->client->request('GET', $adresse);
        $this->assertResponseHeaderSame('Content-Type', 'image/jpeg');

        $this->client->loginUser($this->utilisateur($this->em(), 'ROLE_ATELIER'));

        foreach ([$adresse, '/admin/navires/interventions/1', '/admin/navires/1/interventions/nouvelle'] as $page) {
            $this->client->request('GET', $page);
            $this->assertResponseStatusCodeSame(403, $page);
        }
    }

    /** @return array{0: int, 1: int} Numéros du navire et du ticket */
    private function ticketTermine(): array
    {
        $navire = $this->navire();
        $em = $this->em();
        $salarie = $this->intervenant($em, 'Mikel');
        $ticket = $this->ticket($em, 'Mouette')->setNavire($navire);
        $gestion = static::getContainer()->get(GestionTickets::class);
        $gestion->planifier($ticket, $salarie, new \DateTimeImmutable('-1 day'), 60, 'Compte test');
        $gestion->terminer($ticket, 90, 'Mikel');

        return [$navire->getId(), $ticket->getId()];
    }

    private function navire(): Navire
    {
        $navire = (new Navire())->setNom('Mouette');
        static::getContainer()->get(Navires::class)->creer($navire, (new Proprietaire())->setNom('Alix Fictif'), 'Compte test');

        return $navire;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function nombre(string $classe): int
    {
        return $this->em()->getRepository($classe)->count([]);
    }
}
