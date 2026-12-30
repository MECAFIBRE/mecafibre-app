<?php

namespace App\Tests\Service;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Service\Pointages;
use App\Service\ValidationsSemaine;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ValidationsSemaineTest extends KernelTestCase
{
    use BaseDeDonneesTrait;

    private EntityManagerInterface $em;
    private Pointages $pointages;
    private ValidationsSemaine $validations;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = $this->viderLaBase();
        $this->pointages = static::getContainer()->get(Pointages::class);
        $this->validations = static::getContainer()->get(ValidationsSemaine::class);
    }

    public function testUneSemaineEnCoursNeSeValidePas(): void
    {
        $this->assertFalse($this->validations->validable(new \DateTimeImmutable('monday this week')));
        $this->assertTrue($this->validations->validable(new \DateTimeImmutable('monday last week')));
    }

    public function testLeReposCompensateurNEstCrediteQuApresLAdmin(): void
    {
        $salarie = $this->salarie();
        $lundi = new \DateTimeImmutable('monday last week');
        $this->travailler($salarie, $lundi, heuresParJour: 9, jours: 5); // 45 h, soit 10 h au-delà des 35 h

        $this->validations->validerParLeSalarie($salarie, $lundi);
        $this->assertSame(0, $this->validations->minutesReposAcquises($salarie), 'rien tant que le responsable n\'a pas validé');

        $validation = $this->validations->validerParLAdmin($salarie, $lundi, 'patron@example.com');

        // 10 heures supplémentaires à 1 h 15 l'heure donnent 12 h 30 de repos
        $this->assertSame(750, $validation->getMinutesRepos());
        $this->assertSame(2700, $validation->getMinutesTravaillees());
        $this->assertSame(750, $this->validations->minutesReposAcquises($salarie));
    }

    public function testUneSemaineSansDepassementNeCrediteRien(): void
    {
        $salarie = $this->salarie();
        $lundi = new \DateTimeImmutable('monday last week');
        $this->travailler($salarie, $lundi, heuresParJour: 7, jours: 5); // pile 35 heures

        $validation = $this->validations->validerParLAdmin($salarie, $lundi, 'patron@example.com');

        $this->assertSame(0, $validation->getMinutesRepos());
        $this->assertSame(2100, $validation->getMinutesTravaillees());
    }

    public function testValiderDeuxFoisNeDoublePasLeCompteur(): void
    {
        $salarie = $this->salarie();
        $lundi = new \DateTimeImmutable('monday last week');
        $this->travailler($salarie, $lundi, heuresParJour: 9, jours: 5);

        $this->validations->validerParLAdmin($salarie, $lundi, 'patron@example.com');
        $this->validations->validerParLAdmin($salarie, $lundi, 'patron@example.com');

        $this->assertSame(750, $this->validations->minutesReposAcquises($salarie));
    }

    public function testLesMinutesSontFigeesALaValidation(): void
    {
        $salarie = $this->salarie();
        $lundi = new \DateTimeImmutable('monday last week');
        $this->travailler($salarie, $lundi, heuresParJour: 8, jours: 5);

        $validation = $this->validations->validerParLAdmin($salarie, $lundi, 'patron@example.com');
        $fige = $validation->getMinutesTravaillees();

        // Un pointage ajouté après coup ne doit pas changer une semaine déjà close
        $this->pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'tard-a', $lundi->modify('+5 days')->setTime(8, 0));
        $this->pointages->enregistrer($salarie, Pointage::DEPART, 'Mikel', 'tard-d', $lundi->modify('+5 days')->setTime(12, 0));

        $this->assertSame($fige, $this->validations->pour($salarie, $lundi)->getMinutesTravaillees());
    }

    private function salarie(): Intervenant
    {
        $this->em->persist($salarie = (new Intervenant())->setPrenom('Mikel'));
        $this->em->flush();

        return $salarie;
    }

    private function travailler(Intervenant $salarie, \DateTimeImmutable $lundi, int $heuresParJour, int $jours): void
    {
        for ($jour = 0; $jour < $jours; ++$jour) {
            $debut = $lundi->modify("+$jour days")->setTime(8, 0);
            $this->pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', "a-$jour", $debut);
            $this->pointages->enregistrer($salarie, Pointage::DEPART, 'Mikel', "d-$jour", $debut->modify("+$heuresParJour hours"));
        }
    }
}
