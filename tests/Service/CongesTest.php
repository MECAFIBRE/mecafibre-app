<?php

namespace App\Tests\Service;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Form\ReglesConges;
use App\Service\Conges;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CongesTest extends KernelTestCase
{
    use BaseDeDonneesTrait;

    private EntityManagerInterface $em;
    private Conges $conges;
    private Intervenant $mikel;

    protected function setUp(): void
    {
        $this->em = $this->viderLaBase();
        $this->conges = static::getContainer()->get(Conges::class);
        $this->mikel = $this->intervenant($this->em, 'Mikel')->setCongesDepuis(new \DateTimeImmutable('2026-09-01'));
        $this->em->flush();
    }

    public function testQuatreMoisDonnentDixJours(): void
    {
        $this->assertSame(10.0, $this->restant('2027-01-01'));
        $this->assertSame(7.5, $this->restant('2026-12-31'), 'le mois en cours ne compte pas encore');
    }

    public function testSansSoldeDeDepartRienNEstAnnonce(): void
    {
        $this->assertNull($this->conges->solde($this->intervenant($this->em, 'Nora')));
    }

    public function testUneSemaineCompteSixJoursOuCinqAvecUnFerie(): void
    {
        $this->assertSame(6, $this->jours('2027-01-11', '2027-01-15'));
        $this->assertSame(6, $this->jours('2027-01-11', '2027-01-17'), 'le dimanche ne change rien');
        $this->assertSame(5, $this->jours('2026-07-13', '2026-07-17'), '14 juillet');
        $this->assertSame(0, $this->jours('2027-01-16', '2027-01-17'), 'un week-end seul');

        $this->enOuvres();
        $this->assertSame(5, $this->jours('2027-01-11', '2027-01-15'));
        $this->assertSame(4, $this->jours('2026-07-13', '2026-07-17'));
    }

    public function testLaMaladieDonneDeuxJoursEtLeSansSoldeAucun(): void
    {
        $this->absence(DemandeConge::MALADIE, '2026-09-01', '2026-09-30');
        $this->assertSame(2.0, $this->restant('2026-10-01'));

        $this->absence(DemandeConge::SANS_SOLDE, '2026-10-01', '2026-10-31');
        $this->assertSame(2.0, $this->restant('2026-11-01'));

        $this->absence(DemandeConge::ACCIDENT_TRAVAIL, '2026-11-01', '2026-11-30');
        $this->assertSame(4.5, $this->restant('2026-12-01'));
    }

    public function testUneAnneePleineDonneTrenteJours(): void
    {
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('2026-06-01'));
        $solde = $this->conges->solde($this->mikel, new \DateTimeImmutable('2027-06-01'));

        $this->assertSame([30.0, 0.0], [$solde['precedents'], $solde['en_cours']]);
        $this->assertSame('2028-05-31', $solde['avant_le']->format('Y-m-d'));

        $this->enOuvres();
        $this->assertSame(25.0, $this->restant('2027-06-01'));
    }

    public function testUnePeriodeTermineeSArronditAuJourSuperieur(): void
    {
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('2026-09-16'));

        $this->assertSame(22.0, $this->restant('2027-06-01'), 'huit mois et demi donnent 21,25 jours');
        $this->assertSame(18.75, $this->restant('2027-05-01'));
    }

    public function testLeSoldeDeLaFicheDePaieEtLeRappel(): void
    {
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('2027-01-01'))->setCongesPrecedents(12)->setCongesEnCours(17.5);
        $this->absence(DemandeConge::CONGES_PAYES, '2027-02-01', '2027-02-05');
        $this->absence(DemandeConge::CONGES_PAYES, '2027-04-12', '2027-04-16', DemandeConge::EN_ATTENTE);

        $solde = $this->conges->solde($this->mikel, new \DateTimeImmutable('2027-03-01'));
        $this->assertSame(28.5, $solde['restant'], '12 + 17,5 + 2 mois à 2,5 - 6');
        $this->assertSame([6.0, 6, 6.0], [$solde['pris'], $solde['en_attente'], $solde['a_prendre']]);
        $this->assertTrue($solde['rappel']);
        $this->assertFalse($this->conges->solde($this->mikel, new \DateTimeImmutable('2027-02-28'))['rappel']);
    }

    public function testDepuisLEmbaucheAvecLesCongesDejaPris(): void
    {
        $this->mikel->setCongesDepuis(new \DateTimeImmutable('2024-06-01'))->setCongesDejaPris(48.5);
        $this->assertSame(29.0, $this->restant('2027-01-01'), '2 ans à 30 + 7 mois à 2,5 - 48,5');

        $this->absence(DemandeConge::CONGES_PAYES, '2027-02-01', '2027-02-05');
        $solde = $this->conges->solde($this->mikel, new \DateTimeImmutable('2027-02-01'));
        $this->assertSame([25.5, 54.5, 5.5], [$solde['restant'], $solde['pris'], $solde['a_prendre']]);
    }

    private function restant(string $au): float
    {
        return $this->conges->solde($this->mikel, new \DateTimeImmutable($au))['restant'];
    }

    private function jours(string $debut, string $fin): int
    {
        return $this->conges->jours(DemandeConge::CONGES_PAYES, new \DateTimeImmutable($debut), new \DateTimeImmutable($fin));
    }

    private function enOuvres(): void
    {
        $regles = new ReglesConges();
        $regles->unite = ReglesConges::OUVRES;
        $this->conges->regler($regles);
    }

    private function absence(string $type, string $debut, string $fin, string $statut = DemandeConge::ACCEPTEE): void
    {
        $demande = (new DemandeConge())->setIntervenant($this->mikel)->setType($type)
            ->setDebut(new \DateTimeImmutable($debut))->setFin(new \DateTimeImmutable($fin));
        $this->conges->decider($demande, $statut, 'Test');
    }
}
