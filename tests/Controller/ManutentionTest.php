<?php

namespace App\Tests\Controller;

use App\Entity\Manutention;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Service\Fusions;
use App\Service\Manutentions;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ManutentionTest extends WebTestCase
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

    public function testSaisirPuisVoirSurLePlanning(): void
    {
        $navire = $this->navire('Mouette');
        $this->client->request('GET', '/admin/manutentions/nouvelle?navire='.$navire->getId());

        foreach ([
            [['manutention[navire]' => '', 'manutention[miseATerre]' => '2027-03-02T09:00'], 'Choisissez un bateau'],
            [['manutention[navire]' => (string) $navire->getId(), 'manutention[miseATerre]' => ''], 'au moins une date'],
            [['manutention[miseATerre]' => '2027-03-02T09:00', 'manutention[miseAFlot]' => '2027-03-01T09:00'], 'après la mise à terre'],
        ] as [$saisie, $message]) {
            $this->client->submitForm('Enregistrer', $saisie);
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorTextContains('.carte', $message);
        }

        $this->client->submitForm('Enregistrer', ['manutention[miseAFlot]' => '2027-03-05T14:30', 'manutention[lieu]' => 'Grue du port']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-succes', 'Mouette');

        $page = $this->client->request('GET', '/admin/planning?semaine=2027-03-01');
        $ligne = $page->filter('.manutentions');
        $this->assertStringContainsString('Mise à terre9 h, Mouette', $ligne->filter('[data-jour="2027-03-02"]')->text());
        $this->assertStringContainsString('À terre : Mouette', $ligne->filter('[data-jour="2027-03-03"]')->text());
        $this->assertStringContainsString('Mise à flot14 h 30, Mouette', $ligne->filter('[data-jour="2027-03-05"]')->text());
        $this->assertSame('', trim($ligne->filter('[data-jour="2027-03-01"]')->text()));

        $page = $this->client->request('GET', '/admin/planning/mois?mois=2027-03');
        $this->assertCount(1, $page->filter('[data-jour="2027-03-02"] .bloc-terre'));
        $this->assertStringContainsString('1 à terre', $page->filter('[data-jour="2027-03-04"]')->text());

        $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $this->assertSelectorTextContains('aside', 'Mise à flot 05/03/2027, 14 h 30');
    }

    public function testListeTableauDeBordEtSuppression(): void
    {
        $this->manutention('Goéland', '-3 days');
        $this->manutention('Ondine', '+1 day', '+4 days');
        $this->manutention('Petrel', '-9 days', '-2 days');

        $page = $this->client->request('GET', '/admin/manutentions');
        $tables = $page->filter('table');
        $this->assertStringContainsString('Goéland', $tables->eq(0)->text());
        $this->assertStringContainsString('3 jours', $tables->eq(0)->text());
        $this->assertStringContainsString('À fixer', $tables->eq(0)->text());
        $this->assertStringContainsString('Ondine', $tables->eq(1)->text());
        $this->assertStringContainsString('Petrel', $tables->eq(2)->text());

        $this->client->request('GET', '/admin');
        $this->assertAnySelectorTextContains('.bloc-terre', 'Ondine');
        $this->assertAnySelectorTextContains('.bloc-flot', 'Ondine');

        $this->client->request('GET', '/admin/manutentions');
        $this->client->clickLink('Modifier');
        $this->client->submitForm('Supprimer');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-succes', 'Goéland supprimée');
        $this->assertSame(2, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Manutention::class)->count());
    }

    public function testGlisserSurLePlanning(): void
    {
        $id = $this->manutention('Ondine', '2027-03-02 09:00', '2027-03-04 14:00')->getId();

        $this->glisser($id, 'terre', '2027-03-03');
        $this->assertResponseRedirects('/admin/planning?semaine=2027-03-01');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-succes', 'Mise à terre de Ondine : mercredi 3 mars à 9 h');

        $this->glisser($id, 'terre', '2027-03-05');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.message-erreur', 'après la mise à terre');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertSame('2027-03-03 09:00', $em->find(Manutention::class, $id)->getMiseATerre()->format('Y-m-d H:i'));
    }

    public function testLeWeekEndEtUnBateauSansDateDeMiseAFlot(): void
    {
        $this->manutention('Ondine', '2027-03-06 10:00');
        $this->client->request('GET', '/admin/planning?semaine=2027-03-01');
        $this->assertSelectorTextContains('main', 'Le week-end : mise à terre de Ondine, samedi 6 mars à 10 h.');
        $this->client->request('GET', '/admin/planning/mois?mois=2027-03');
        $this->assertSelectorTextContains('main', 'samedi 6 mars à 10 h.');

        $calendrier = static::getContainer()->get(Manutentions::class)->calendrier(new \DateTimeImmutable('2027-06-01'), new \DateTimeImmutable('2027-06-02'));
        $this->assertCount(1, $calendrier['2027-06-01']['a_terre'], 'à terre tant que la mise à flot n\'est pas fixée');
    }

    public function testFusionEtSuppressionDuNavire(): void
    {
        $garde = $this->navire('Mouette');
        $autre = $this->navire('Mouette II');
        $manutention = $this->manutention('', '2027-03-02 09:00')->setNavire($autre)->setBateauNom(null);
        $this->em->flush();
        $id = $manutention->getId();

        static::getContainer()->get(Fusions::class)->fusionner($garde, $autre, []);
        $manutention = $this->em->find(Manutention::class, $id);
        $this->assertSame('Mouette', $manutention->getNavire()?->getNom());

        static::getContainer()->get(Navires::class)->supprimer($manutention->getNavire());
        $this->em->clear();
        $manutention = $this->em->find(Manutention::class, $id);
        $this->assertNull($manutention->getNavire());
        $this->assertSame('Mouette', $manutention->getBateau());
    }

    private function navire(string $nom): Navire
    {
        static::getContainer()->get(Navires::class)->creer($navire = (new Navire())->setNom($nom), (new Proprietaire())->setNom('Alix Fictif'), 'Test');

        return $navire;
    }

    private function manutention(string $bateau, string $terre, ?string $flot = null): Manutention
    {
        $this->em->persist($manutention = (new Manutention())->setBateauNom($bateau)->setMiseATerre(new \DateTimeImmutable($terre))->setMiseAFlot(null === $flot ? null : new \DateTimeImmutable($flot)));
        $this->em->flush();

        return $manutention;
    }

    private function glisser(int $id, string $mouvement, string $jour): void
    {
        $page = $this->client->request('GET', '/admin/planning?semaine=2027-03-01');
        $jeton = $page->filter('form[data-planning-target] input[name="_token"]')->attr('value');
        $this->client->request('POST', "/admin/planning/manutentions/$id/$mouvement", ['jour' => $jour, 'semaine' => '2027-03-01', '_token' => $jeton], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
