<?php

namespace App\Tests\Controller;

use App\Entity\Intervention;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Rappels d'entretien et filtres de la page Navires. */
class RappelEntretienTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->utilisateur($this->viderLaBase(), 'ROLE_ADMIN'));
    }

    public function testUnRappelSAfficheAuBonMoment(): void
    {
        $navire = $this->navire('Mouette')->addMoteur((new MoteurNavire())->setMarque('Moteur A')->setHeures(400));
        $em = $this->em();
        $em->persist((new RappelEntretien($navire))->setLibelle('Date proche')->setEcheance(new \DateTimeImmutable('+20 days')));
        $em->persist((new RappelEntretien($navire))->setLibelle('Date lointaine')->setEcheance(new \DateTimeImmutable('+3 months')));
        $em->persist((new RappelEntretien($navire))->setLibelle('Heures atteintes')->setHeures(400));
        $em->persist((new RappelEntretien($navire))->setLibelle('Heures futures')->setHeures(500));
        $em->flush();

        $this->assertSame(['Date proche', 'Heures atteintes'], $this->dus());

        // Les heures notées dans une intervention comptent aussi
        $em = $this->em();
        $em->persist($this->intervention($em->find(Navire::class, $navire->getId()), 'today')->setHeuresMoteur(510));
        $em->flush();
        $this->assertSame(['Date proche', 'Heures atteintes', 'Heures futures'], $this->dus());

        $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $this->client->submitForm('Entretien fait');
        $this->assertCount(2, $this->dus());
    }

    public function testUnRappelDemandeUneDateOuDesHeures(): void
    {
        $navire = $this->navire('Mouette')->getId();
        $this->client->request('GET', '/admin/navires/'.$navire);
        $this->client->clickLink('Ajouter un rappel');
        $this->client->submitForm('Enregistrer', ['rappel_entretien[libelle]' => 'Vidange']);
        $this->assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', ['rappel_entretien[libelle]' => 'Vidange', 'rappel_entretien[heures]' => '500']);
        $this->assertStringContainsString('à 500 heures moteur', $this->client->followRedirect()->filter('#rappels')->text());

        $this->client->submitForm('Supprimer le navire');
        $this->assertSame(0, $this->em()->getRepository(RappelEntretien::class)->count([]));
    }

    public function testLesFiltres(): void
    {
        $em = $this->em();
        $ouvert = $this->navire('Ticket ouvert');
        $this->ticket($em, 'Ticket ouvert')->setNavire($ouvert);
        $travaux = $this->navire('Chantier')->setSituation('en_travaux');
        $em->persist($this->intervention($travaux, 'today'));
        $prevoir = $this->navire('Prévoir');
        $em->persist($this->intervention($prevoir, '-2 months')->setAPrevoir('Courroie'));
        $ancien = $this->navire('Ancien');
        $em->persist($this->intervention($ancien, '-2 years'));
        $fini = $this->navire('Fini');
        $em->persist($this->intervention($fini, '-2 months')->setAPrevoir('Hélice')->setPrevuFait(true));
        $this->navire('Loin')->setSituation('parti');
        $recent = $this->navire('Ticket fini');
        $this->ticket($em, 'Ticket fini')->setNavire($recent)->setStatut(Ticket::STATUT_TERMINE)->setTermineLe(new \DateTimeImmutable('-1 month'));
        $em->flush();

        foreach (['tickets' => ['Ticket ouvert'], 'travaux' => ['Chantier'], 'prevoir' => ['Prévoir'], 'ancien' => ['Ancien', 'Ticket ouvert'], 'rappels' => [], 'inconnu' => ['Ancien', 'Chantier', 'Fini', 'Loin', 'Prévoir', 'Ticket fini', 'Ticket ouvert']] as $filtre => $attendu) {
            $page = $this->client->request('GET', '/admin/navires?filtre='.$filtre);
            $this->assertSame($attendu, $page->filter('.ligne-bateau h2')->each(static fn ($titre) => $titre->text()), $filtre);
        }

        $this->client->request('GET', '/admin/navires/export?filtre=prevoir');
        $this->assertStringNotContainsString('Chantier', (string) $this->client->getResponse()->getContent());
    }

    /** @return list<string> */
    private function dus(): array
    {
        $noms = $this->client->request('GET', '/admin/navires')->filter('a[href$="#rappels"] span:first-child')->each(static fn ($ligne) => trim(str_replace('Mouette', '', $ligne->text())));
        sort($noms);

        return $noms;
    }

    private function intervention(Navire $navire, string $jour): Intervention
    {
        return (new Intervention($navire))->setJour(new \DateTimeImmutable($jour))->setType('mecanique')->setDescription('Travail fictif')->signer('Compte test', new \DateTimeImmutable());
    }

    private function navire(string $nom): Navire
    {
        $navire = (new Navire())->setNom($nom);
        static::getContainer()->get(Navires::class)->creer($navire, (new Proprietaire())->setNom('Alix Fictif'), 'Compte test');

        return $navire;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
