<?php

namespace App\Tests\Controller;

use App\Entity\DeclarationChantier;
use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Service\CodesPointage;
use App\Service\Pointages;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ChantierTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private const SECRET = 'secret-de-test-tablette';
    private const CODE = '4731';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testLeSalarieDeclareSesHeuresDepuisLaTablette(): void
    {
        $salarie = $this->salarie();
        $this->sIdentifier($salarie);

        $this->client->request('GET', "/atelier/pointage/{$salarie->getId()}/chantier");
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Envoyer la déclaration', [
            'chantier' => 'Antares 6,40 au ponton B',
            'jour' => (new \DateTimeImmutable('yesterday'))->format('Y-m-d'),
            'debut' => '08:00',
            'fin' => '16:30',
            'pause' => '30',
        ]);

        $this->assertStringContainsString('Un responsable doit les valider', $this->client->followRedirect()->text());

        $declarations = $this->em->getRepository(DeclarationChantier::class)->findAll();
        $this->assertCount(1, $declarations);
        $this->assertTrue($declarations[0]->enAttente());
        $this->assertSame(480, $declarations[0]->minutesTravaillees(), '8 h 30 moins 30 min de pause');
    }

    public function testTantQueLeResponsableNAPasValideLesHeuresNeComptentPas(): void
    {
        $salarie = $this->salarie();
        $this->declaration($salarie);

        $pointages = static::getContainer()->get(Pointages::class);
        $hier = new \DateTimeImmutable('yesterday');

        $this->assertSame(0, $pointages->minutesTravaillees($salarie, $hier->setTime(0, 0), $hier->modify('+1 day')->setTime(0, 0)));
    }

    public function testAccepterCreeLesPointagesEtLesCompteDansLesHeures(): void
    {
        $salarie = $this->salarie();
        $declaration = $this->declaration($salarie);

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/heures?lundi='.(new \DateTimeImmutable('yesterday'))->format('Y-m-d'));
        $this->client->submitForm('Accepter');

        $this->assertStringContainsString('Heures de chantier acceptées', $this->client->followRedirect()->text());

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $apres = $em->getRepository(DeclarationChantier::class)->find($declaration->getId());
        $this->assertSame(DeclarationChantier::ACCEPTEE, $apres->getStatut());

        // Les pointages créés portent le nom du salarié et celui du responsable
        $pointages = $em->getRepository(Pointage::class)->findAll();
        $this->assertCount(4, $pointages, 'arrivée, début et fin de pause, départ');
        $this->assertSame(Pointage::SOURCE_CHANTIER, $pointages[0]->getSource());
        $this->assertStringContainsString('validé par', $pointages[0]->getSaisiPar());

        $hier = new \DateTimeImmutable('yesterday');
        $this->assertSame(480, static::getContainer()->get(Pointages::class)
            ->minutesTravaillees($salarie, $hier->setTime(0, 0), $hier->modify('+1 day')->setTime(0, 0)));
    }

    public function testRefuserSansMotifNeDecideRien(): void
    {
        $salarie = $this->salarie();
        $declaration = $this->declaration($salarie);

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/heures?lundi='.(new \DateTimeImmutable('yesterday'))->format('Y-m-d'));
        $this->client->submitForm('Refuser', ['raison' => '']);

        $this->assertStringContainsString('Indiquez pourquoi vous refusez', $this->client->followRedirect()->text());

        $apres = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(DeclarationChantier::class)->find($declaration->getId());
        $this->assertTrue($apres->enAttente());
        $this->assertCount(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Pointage::class)->findAll());
    }

    private function salarie(): Intervenant
    {
        $salarie = (new Intervenant())->setPrenom('Mikel')
            ->setCodePointage(static::getContainer()->get(CodesPointage::class)->hacher(self::CODE));
        $this->em->persist($salarie);
        $this->em->flush();

        return $salarie;
    }

    private function sIdentifier(Intervenant $salarie): void
    {
        $this->client->request('GET', '/atelier/pointage/activer/'.self::SECRET);
        $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/verifier", ['code' => self::CODE]);
        $this->client->followRedirect();
    }

    private function declaration(Intervenant $salarie): DeclarationChantier
    {
        $declaration = (new DeclarationChantier())
            ->setIntervenant($salarie)
            ->setJour((new \DateTimeImmutable('yesterday'))->setTime(0, 0))
            ->setDebut(new \DateTimeImmutable('08:00'))
            ->setFin(new \DateTimeImmutable('16:30'))
            ->setMinutesPause(30)
            ->setChantier('Antares 6,40 au ponton B');
        $this->em->persist($declaration);
        $this->em->flush();

        return $declaration;
    }
}
