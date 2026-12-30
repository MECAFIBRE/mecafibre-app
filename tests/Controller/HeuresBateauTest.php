<?php

namespace App\Tests\Controller;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Entity\Ticket;
use App\Service\Pointages;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class HeuresBateauTest extends WebTestCase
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

    public function testLesHeuresSontRegroupeesParBateauEtTriees(): void
    {
        $this->intervention('Antares 6,40', 120);
        $this->intervention('Antares 6,40', 180);
        $this->intervention('Voilier Sangria', 90);

        $page = $this->client->request('GET', '/admin/heures/bateaux');
        $this->assertResponseIsSuccessful();
        $texte = $page->text();

        // Antares : 2 h + 3 h = 5 h, en tête car c'est le plus long
        $this->assertStringContainsString('5 h 00', $texte);
        $this->assertStringContainsString('1 h 30', $texte);
        $this->assertStringContainsString('6 h 30', $texte, 'le total de tous les bateaux');

        $lignes = $page->filter('tbody tr');
        $this->assertStringContainsString('Antares', $lignes->eq(0)->text(), 'le bateau le plus long en premier');
    }

    public function testUneInterventionNonTermineeNeComptePas(): void
    {
        $this->intervention('Antares 6,40', 120);
        $this->intervention('Jamais finie', null);

        $page = $this->client->request('GET', '/admin/heures/bateaux');

        $this->assertStringNotContainsString('Jamais finie', $page->text());
    }

    public function testLeFiltreParAnneeNeGardeQueLAnneeChoisie(): void
    {
        $this->intervention('Antares 6,40', 120, new \DateTimeImmutable('2025-06-15'));
        $this->intervention('Voilier Sangria', 60, new \DateTimeImmutable('2026-06-15'));

        $page = $this->client->request('GET', '/admin/heures/bateaux?annee=2025');

        $this->assertStringContainsString('Antares', $page->text());
        $this->assertStringNotContainsString('Sangria', $page->text());
    }

    public function testLaPageDesHeuresMontreLesTotauxMoisEtAnnee(): void
    {
        $salarie = (new Intervenant())->setPrenom('Mikel');
        $this->em->persist($salarie);
        $this->em->flush();

        $pointages = static::getContainer()->get(Pointages::class);
        $lundi = new \DateTimeImmutable('monday this week');
        $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'a', $lundi->setTime(8, 0));
        $pointages->enregistrer($salarie, Pointage::DEPART, 'Mikel', 'd', $lundi->setTime(16, 0));

        $page = $this->client->request('GET', '/admin/heures?lundi='.$lundi->format('Y-m-d'));

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('cette semaine', $page->text());
        $this->assertStringContainsString('depuis janvier', $page->text());
    }

    private function intervention(string $bateau, ?int $minutes, ?\DateTimeImmutable $termine = null): void
    {
        $ticket = $this->ticket($this->em, $bateau);

        if (null !== $minutes) {
            $ticket->setDureeReelle($minutes)->setTermineLe($termine ?? new \DateTimeImmutable());
        }

        $this->em->flush();
    }
}
