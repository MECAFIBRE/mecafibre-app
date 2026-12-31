<?php

namespace App\Tests\Service;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Service\GestionTickets;
use App\Service\Planning;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class PlanningTest extends KernelTestCase
{
    use BaseDeDonneesTrait;
    use ClockSensitiveTrait;

    private EntityManagerInterface $em;
    private Planning $planning;
    private GestionTickets $gestion;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(new \DateTimeImmutable('2026-12-28 10:10'));
        $this->em = $this->viderLaBase();
        $this->planning = self::getContainer()->get(Planning::class);
        $this->gestion = self::getContainer()->get(GestionTickets::class);
    }

    public function testUneInterventionLonguePasseLesJoursFermes(): void
    {
        // Jeudi 31 décembre, deux journées : le vendredi est férié, puis c'est le week-end
        $segments = $this->planning->decouper(new \DateTimeImmutable('2026-12-31 08:00'), 960);

        $this->assertSame(
            ['2026-12-31 08:00 16:00', '2027-01-04 08:00 16:00'],
            array_map(static fn ($s) => $s->debut->format('Y-m-d H:i').$s->fin->format(' H:i'), $segments),
        );
    }

    public function testUnDebutTardifDebordeSurLeLendemain(): void
    {
        $segments = $this->planning->decouper(new \DateTimeImmutable('2026-12-29 16:30'), 180);

        $this->assertSame([90, 90], array_map(static fn ($s) => $s->getMinutes(), $segments));
        $this->assertSame('2026-12-30 08:00', $segments[1]->debut->format('Y-m-d H:i'));
    }

    public function testConflitSeulementSiLesHeuresSeChevauchent(): void
    {
        $sylvain = $this->intervenant($this->em, 'Sylvain');
        $pris = $this->planifie($sylvain, '2026-12-29 09:00', 120);

        $this->assertSame($pris, $this->planning->conflit($sylvain, new \DateTimeImmutable('2026-12-29 10:00'), 60)?->ticket);
        $this->assertNull($this->planning->conflit($sylvain, new \DateTimeImmutable('2026-12-29 11:00'), 60));
        $this->assertNull($this->planning->conflit($sylvain, new \DateTimeImmutable('2026-12-29 10:00'), 60, $pris));
        $this->assertNull($this->planning->conflit($this->intervenant($this->em, 'Yohan'), new \DateTimeImmutable('2026-12-29 10:00'), 60));
    }

    public function testUnTicketEnStandbyLibereLeCreneau(): void
    {
        $sylvain = $this->intervenant($this->em, 'Sylvain');
        $this->gestion->bloquer($this->planifie($sylvain, '2026-12-29 09:00', 120), 'piece', 'Sylvain');

        $this->assertNull($this->planning->conflit($sylvain, new \DateTimeImmutable('2026-12-29 09:00'), 60));
    }

    public function testPremierCreneau(): void
    {
        $sylvain = $this->intervenant($this->em, 'Sylvain');
        $this->planifie($sylvain, '2026-12-28 10:00', 480);

        // Il reste moins d'une demi-journée lundi : on ne coupe pas, on passe à mardi
        $creneau = $this->planning->premierCreneau([[$sylvain]], 240);
        $this->assertSame('2026-12-29 08:00', $creneau->debut->format('Y-m-d H:i'));

        // Une autre personne est libre tout de suite, à la prochaine demi-heure
        $creneau = $this->planning->premierCreneau([[$sylvain], [$yohan = $this->intervenant($this->em, 'Yohan')]], 240);
        $this->assertSame([$yohan], $creneau->equipe);
        $this->assertSame('2026-12-28 10:30', $creneau->debut->format('Y-m-d H:i'));

        // À deux, il faut que les deux soient libres
        $creneau = $this->planning->premierCreneau([[$sylvain, $yohan]], 240);
        $this->assertSame('2026-12-29 08:00', $creneau->debut->format('Y-m-d H:i'));
    }

    private function planifie(Intervenant $intervenant, string $debut, int $minutes): Ticket
    {
        $ticket = $this->ticket($this->em);
        $this->gestion->planifier($ticket, $intervenant, new \DateTimeImmutable($debut), $minutes, 'Test');

        return $ticket;
    }
}
