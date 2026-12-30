<?php

namespace App\Tests\Controller;

use App\Entity\Intervention;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\PhotoNavire;
use App\Entity\Proprietaire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use App\Service\AnciensProprietaires;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** Fusion de deux fiches, vente du navire, effacement des coordonnées d'un ancien propriétaire. */
class VieDuNavireTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->utilisateur($this->viderLaBase(), 'ROLE_ADMIN'));
    }

    public function testLaFusionNePerdRien(): void
    {
        $alix = (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01');
        $garde = $this->navire('Mouette', $alix, 'ST C1')->setPort('Hendaye')->setNotes('Note gardée')->setReferences(['huile' => '15W40']);
        $autre = $this->navire('La Mouette', $alix, 'ST C2')->setModele('Vedette')->setNotes('Note reprise')->setReferences(['turbine' => 'T1'])->setClesAtelier(true);
        $autre->ajouterProprietaire($sacha = (new Proprietaire())->setNom('Sacha Fictif'));
        $em = $this->em();
        $em->persist($sacha);

        foreach ([$garde, $autre] as $navire) {
            $navire->addMoteur((new MoteurNavire())->setMarque('Moteur '.$navire->getNom()));
            $navire->getPhotos()->add(new PhotoNavire($navire, 'fictive-'.$navire->getId().'.jpg', 0));
            $this->ticket($em, $navire->getNom())->setNavire($navire);
            $em->persist((new RappelEntretien($navire))->setLibelle('Vidange')->setHeures(500));
            $em->persist((new Intervention($navire))->setJour(new \DateTimeImmutable('2025-01-01'))->setType('mecanique')->setDescription('Travail sur '.$navire->getNom())->signer('Compte test', new \DateTimeImmutable()));
        }

        $em->flush();
        [$idGarde, $idAutre] = [$garde->getId(), $autre->getId()];

        $page = $this->client->request('GET', "/admin/navires/$idGarde/fusionner");
        $this->assertStringContainsString('La Mouette', $page->text());
        $page = $this->client->request('GET', "/admin/navires/$idGarde/fusionner?avec=$idAutre");
        $this->assertStringContainsString("Rien n'est encore changé", $page->text());
        $this->assertSame(2, $this->nombre(Navire::class), "l'aperçu ne change rien");

        $this->client->submitForm('Fusionner les deux fiches', ['choix[immatriculation]' => 'autre']);
        $this->assertResponseRedirects("/admin/navires/$idGarde");
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $em = $this->em();
        $em->clear();
        $this->assertNull($em->find(Navire::class, $idAutre));
        $relu = $em->find(Navire::class, $idGarde);
        $this->assertSame(['Mouette', 'ST C2', 'Hendaye', 'Vedette', true], [$relu->getNom(), $relu->getImmatriculation(), $relu->getPort(), $relu->getModele(), $relu->isClesAtelier()]);
        $this->assertEquals(['huile' => '15W40', 'turbine' => 'T1'], $relu->getReferences());

        foreach (['Note gardée', 'Note reprise', 'La Mouette', 'Immatriculation : ST C1'] as $attendu) {
            $this->assertStringContainsString($attendu, $relu->getNotes());
        }

        $this->assertSame(['Alix Fictif', 'Sacha Fictif'], array_map(static fn (Proprietaire $p) => $p->getNom(), $relu->getProprietaires()));
        $this->assertCount(2, $relu->getMoteurs());
        $this->assertSame([0, 1], array_values($relu->getPhotos()->map(static fn (PhotoNavire $p) => $p->getPosition())->toArray()));

        foreach ([Ticket::class, Intervention::class, RappelEntretien::class] as $classe) {
            $this->assertCount(2, $em->getRepository($classe)->findBy(['navire' => $relu]), $classe);
        }
    }

    public function testLaVenteGardeLHistoriqueEtLesDates(): void
    {
        $navire = $this->navire('Mouette', (new Proprietaire())->setNom('Alix Fictif'));
        $this->ticket($this->em(), 'Mouette')->setNavire($navire);
        $this->em()->flush();
        $adresse = '/admin/navires/'.$navire->getId();

        $this->client->request('GET', $adresse);
        $this->client->clickLink('Changer de propriétaire');
        $this->client->submitForm('Enregistrer', ['changement_proprietaire[proprietaire][nouveau][nom]' => 'Sacha Fictif', 'changement_proprietaire[le]' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d')]);
        $this->assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', ['changement_proprietaire[proprietaire][nouveau][nom]' => 'Sacha Fictif', 'changement_proprietaire[le]' => '2026-03-15']);
        $page = $this->client->followRedirect();

        $this->assertSame('Sacha Fictif', $page->filter('.proprietaire h3')->text());
        $this->assertMatchesRegularExpression("~Alix Fictif\\s?Jusqu'au 15/03/2026~", $page->filter('aside')->text());
        $this->assertCount(1, $page->filter('.chronologie li'));

        // La vente suivante montre la période complète de Sacha
        $this->client->request('GET', $adresse.'/changer-proprietaire');
        $this->client->submitForm('Enregistrer', ['changement_proprietaire[proprietaire][nouveau][nom]' => 'Camille Fictif', 'changement_proprietaire[le]' => '2026-01-01']);
        $this->assertResponseStatusCodeSame(422, "avant l'arrivée de Sacha");
        $this->client->submitForm('Enregistrer', ['changement_proprietaire[proprietaire][nouveau][nom]' => 'Camille Fictif', 'changement_proprietaire[le]' => '2026-06-01']);
        $this->assertStringContainsString('Du 15/03/2026 au 01/06/2026', $this->client->followRedirect()->filter('aside')->text());
    }

    public function testLesCoordonneesDUnAncienProprietaireSontEffaceesApresLeDelai(): void
    {
        $alix = (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 00')->setEmail('alix@example.com')->setAdresse('1 quai Fictif');
        $actuel = (new Proprietaire())->setNom('Sacha Fictif')->setTelephone('06 39 98 00 02');
        $navire = $this->navire('Mouette', $alix);
        $em = $this->em();
        $ancien = $this->ticket($em, 'Mouette')->setNavire($navire)->setStatut(Ticket::STATUT_TERMINE)->setTermineLe(new \DateTimeImmutable('-5 years -2 months'));
        $sien = $this->ticket($em, 'Mouette')->setNavire($navire)->setTelephone('06 39 98 00 02')->setStatut(Ticket::STATUT_TERMINE)->setTermineLe(new \DateTimeImmutable('-5 years -2 months'));
        static::getContainer()->get(Navires::class)->changerProprietaire($navire, [$navire->getProprietes()->first()], $actuel, new \DateTimeImmutable('-4 years -11 months'));
        $anciens = static::getContainer()->get(AnciensProprietaires::class);

        $this->assertSame(0, $anciens->effacer(), 'moins de cinq ans');
        $this->assertSame('06 39 98 00 00', $alix->getTelephone());

        $this->client->request('GET', '/admin/navires/proprietaires');
        $this->client->submitForm('Enregistrer', ['annees' => '4']);
        $this->assertResponseRedirects();
        $commande = new CommandTester((new Application(static::$kernel))->find('app:proprietaires:effacer-anciens'));
        $commande->execute([]);
        $this->assertStringContainsString('Coordonnées effacées : 1', $commande->getDisplay());

        $em = $this->em();
        $em->clear();
        $relu = $em->find(Proprietaire::class, $alix->getId());
        $this->assertSame(['Alix Fictif', null, null, null], [$relu->getNom(), $relu->getTelephone(), $relu->getEmail(), $relu->getAdresse()]);
        $this->assertSame('', $em->find(Ticket::class, $ancien->getId())->getTelephone());
        $this->assertSame('06 39 98 00 02', $em->find(Ticket::class, $sien->getId())->getTelephone(), 'le propriétaire actuel garde ses coordonnées');
        $this->assertSame('06 39 98 00 02', $em->find(Proprietaire::class, $actuel->getId())->getTelephone());
        $this->client->request('GET', '/admin/tickets/'.$ancien->getId());
        $this->assertResponseIsSuccessful();
    }

    private function navire(string $nom, Proprietaire $proprietaire, ?string $immatriculation = null): Navire
    {
        $navire = (new Navire())->setNom($nom)->setImmatriculation($immatriculation);
        static::getContainer()->get(Navires::class)->creer($navire, $proprietaire, 'Compte test');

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
