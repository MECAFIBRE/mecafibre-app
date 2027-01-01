<?php

namespace App\Tests\Controller;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Entity\PointageSecours;
use App\Entity\ValidationSemaine;
use App\Service\CodesPointage;
use App\Service\Pointages;
use App\Service\PointagesSecours;
use App\Service\Tablette;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PointageTest extends WebTestCase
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

    public function testLaPageNExistePasSansLaTablette(): void
    {
        $this->salarie('Mikel');

        foreach (['/atelier/pointage', '/atelier/pointage/activer/mauvais-secret'] as $adresse) {
            $this->client->request('GET', $adresse);
            $this->assertResponseStatusCodeSame(404, $adresse);
        }
    }

    public function testLaTabletteActiveeVoitLesSalaries(): void
    {
        $this->salarie('Mikel');
        $this->activerLaTablette();

        $page = $this->client->request('GET', '/atelier/pointage');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Mikel', $page->text());
    }

    public function testUnPrestataireNePeutPasPointer(): void
    {
        $this->salarie('Mikel');
        $prestataire = $this->salarie('Externe');
        $prestataire->setType(Intervenant::TYPE_PRESTATAIRE);
        $this->em->flush();

        $this->activerLaTablette();
        $page = $this->client->request('GET', '/atelier/pointage');

        $this->assertStringContainsString('Mikel', $page->text());
        $this->assertCount(1, $page->filter('[data-pointage-target="salarie"]'));
        $this->client->request('GET', "/atelier/pointage/{$prestataire->getId()}");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnMauvaisCodeNePointePas(): void
    {
        $salarie = $this->salarie('Mikel');
        $this->activerLaTablette();

        $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/verifier", ['code' => '0000']);
        $this->assertStringContainsString('Code incorrect', $this->client->followRedirect()->text());

        $this->client->request('GET', "/atelier/pointage/{$salarie->getId()}/actions");
        $this->assertResponseRedirects("/atelier/pointage/{$salarie->getId()}");
    }

    public function testLeParcoursCompletEnregistreLaJournee(): void
    {
        $salarie = $this->salarie('Mikel');
        $this->activerLaTablette();

        $this->pointer($salarie, Pointage::ARRIVEE);
        $this->pointer($salarie, Pointage::PAUSE_DEBUT);
        $this->pointer($salarie, Pointage::PAUSE_FIN);
        $this->pointer($salarie, Pointage::DEPART);

        $lignes = $this->em->getRepository(Pointage::class)->findBy([], ['id' => 'ASC']);
        $this->assertCount(4, $lignes);
        $this->assertSame(Pointage::SOURCE_TABLETTE, $lignes[0]->getSource());
        $this->assertSame('Mikel', $lignes[0]->getSaisiPar());
    }

    public function testApresUnPointageLeSalarieResteSurSonMenu(): void
    {
        $salarie = $this->salarie('Mikel');
        $this->activerLaTablette();
        $adresse = "/atelier/pointage/{$salarie->getId()}";

        $this->client->request('POST', "$adresse/verifier", ['code' => self::CODE]);
        $page = $this->client->request('GET', "$adresse/actions")->filter('[data-controller="pointage"]');
        $this->assertSame("$adresse/menu", $page->attr('data-pointage-suite-value'));

        $this->client->request('POST', "$adresse/recevoir", [
            'type' => Pointage::ARRIVEE,
            'cle' => 'cle-du-pointage-direct',
            'preuve' => $page->attr('data-pointage-preuve-value'),
            'secondes' => '0',
        ]);
        $this->assertResponseIsSuccessful();

        $menu = $this->client->request('GET', "$adresse/menu");
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('enregistré à', $menu->text());

        $this->client->click($menu->selectLink('Quitter')->link());
        $this->client->request('GET', "$adresse/menu");
        $this->assertResponseRedirects($adresse, null, 'le code est redemandé après « Quitter »');
    }

    public function testLeMemePointageEnvoyeDeuxFoisNeCompteQuUneFois(): void
    {
        $salarie = $this->salarie('Mikel');
        $this->activerLaTablette();

        $this->pointer($salarie, Pointage::ARRIVEE, 'cle-identique');
        // La tablette renvoie son pointage mis de côté hors connexion
        $this->pointer($salarie, Pointage::ARRIVEE, 'cle-identique', attendreRefus: true);

        $this->assertCount(1, $this->em->getRepository(Pointage::class)->findAll());
    }

    public function testUnPointageRenvoyeApresUneCoupureGardeSonHeure(): void
    {
        $salarie = $this->salarie('Mikel');
        $this->activerLaTablette();
        $ilYATroisHeures = time() - 10800;
        $envoi = [
            'type' => Pointage::ARRIVEE,
            'cle' => 'cle-gardee-hors-connexion',
            'preuve' => static::getContainer()->get(Tablette::class)->preuve($salarie, $ilYATroisHeures),
            'secondes' => '15',
        ];

        // Aucune session ouverte : le code a expiré depuis longtemps. Le second envoi est un doublon.
        foreach ([1, 2] as $essai) {
            $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/recevoir", $envoi);
            $this->assertResponseIsSuccessful("envoi $essai");
        }

        $lignes = $this->em->getRepository(Pointage::class)->findAll();
        $this->assertCount(1, $lignes);
        $this->assertSame(date('Y-m-d H:i:s', $ilYATroisHeures + 15), $lignes[0]->getMoment()->format('Y-m-d H:i:s'));
    }

    public function testUnPointageSansPreuveValableEstRefuse(): void
    {
        $mikel = $this->salarie('Mikel');
        $nora = $this->salarie('Nora');
        $preuve = static::getContainer()->get(Tablette::class)->preuve($mikel, time() - 60);
        $adresse = "/atelier/pointage/{$mikel->getId()}/recevoir";
        $envoi = ['type' => Pointage::ARRIVEE, 'cle' => 'cle-gardee-hors-connexion', 'preuve' => $preuve, 'secondes' => '5'];

        $this->client->request('POST', $adresse, $envoi);
        $this->assertResponseStatusCodeSame(404, 'un autre appareil que la tablette');

        $this->activerLaTablette();
        $this->client->request('POST', "/atelier/pointage/{$nora->getId()}/recevoir", $envoi);
        $this->assertResponseStatusCodeSame(422, 'la preuve d\'un collègue');

        foreach ([['preuve' => ''], ['preuve' => (time() - 9000).strstr($preuve, '.')], ['secondes' => '500'], ['secondes' => '-5'], ['type' => 'autre']] as $faux) {
            $this->client->request('POST', $adresse, $faux + $envoi);
            $this->assertResponseStatusCodeSame(422, json_encode($faux));
        }

        $this->assertCount(0, $this->em->getRepository(Pointage::class)->findAll());
    }

    public function testLaTabletteResteSurLePointage(): void
    {
        $this->salarie('Mikel');
        $this->activerLaTablette();

        $page = $this->client->request('GET', '/atelier/pointage');
        $this->assertCount(0, $page->filter('[data-controller="inactivite"]'));

        $page = $this->client->click($page->filter('.visages a')->link());
        $this->assertSame('/atelier/pointage', $page->filter('main')->attr('data-inactivite-url-value'));
    }

    public function testUnPointageDeSecoursAttendUnResponsable(): void
    {
        $salarie = $this->salarie('Mikel');
        $adresse = "/atelier/pointage/{$salarie->getId()}/secours";
        // Horloge de la tablette en avance d'un jour : seul l'écart de deux minutes compte
        $envoye = (time() + 86400) * 1000;
        $envoi = ['type' => Pointage::ARRIVEE, 'cle' => 'cle-de-secours-numero-1', 'appuye_a' => (string) ($envoye - 120000), 'envoye_a' => (string) $envoye];

        $this->client->request('POST', $adresse, $envoi);
        $this->assertResponseStatusCodeSame(404, 'un autre appareil que la tablette');

        $this->activerLaTablette();

        foreach ([1, 2] as $essai) {
            $this->client->request('POST', $adresse, $envoi);
            $this->assertResponseIsSuccessful("envoi $essai");
        }

        $secours = $this->em->getRepository(PointageSecours::class)->findAll();
        $this->assertCount(1, $secours);
        $this->assertEqualsWithDelta(time() - 120, $secours[0]->getMoment()->getTimestamp(), 10);
        $this->assertCount(0, $this->em->getRepository(Pointage::class)->findAll(), 'rien ne compte avant validation');

        $lundi = $secours[0]->getMoment()->modify('monday this week')->format('Y-m-d');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/heures?lundi='.$lundi);
        $this->client->submitForm('Refuser');
        $this->assertStringContainsString('pourquoi vous refusez', $this->client->followRedirect()->text());
        $this->client->submitForm('Accepter');
        $this->assertStringNotContainsString('Pointages de secours', $this->client->followRedirect()->text());

        $pointages = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Pointage::class)->findAll();
        $this->assertCount(1, $pointages);
        $this->assertSame(Pointage::SOURCE_SECOURS, $pointages[0]->getSource());
        $this->assertStringContainsString('validé par', $pointages[0]->getSaisiPar());
    }

    public function testUnSecoursEnAttentePermetLaSuiteEtBloqueLaSemaine(): void
    {
        $salarie = $this->salarie('Mikel');
        $secours = static::getContainer()->get(PointagesSecours::class);
        $secours->recevoir($salarie, Pointage::ARRIVEE, new \DateTimeImmutable('today 00:00:01'), 'cle-de-secours-numero-1');
        $this->assertContains(Pointage::DEPART, static::getContainer()->get(Pointages::class)->actionsPossibles($salarie));

        $lundi = new \DateTimeImmutable('monday last week');
        $secours->recevoir($salarie, Pointage::ARRIVEE, $lundi->setTime(8, 0), 'cle-de-secours-numero-2');
        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/heures?lundi='.$lundi->format('Y-m-d'));
        $this->client->submitForm('Valider la semaine');
        $this->assertStringContainsString("d'abord les pointages de secours", $this->client->followRedirect()->text());
        $this->assertCount(0, $this->em->getRepository(ValidationSemaine::class)->findAll());
    }

    public function testUneCorrectionLaisseLOriginalVisible(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);

        $original = $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'cle-1', new \DateTimeImmutable('today 08:30'));
        $pointages->corriger($original, new \DateTimeImmutable('today 07:30'), 'Patron', 'Badge oublié le matin');

        $toutes = $this->em->getRepository(Pointage::class)->findBy([], ['id' => 'ASC']);
        $this->assertCount(2, $toutes, "l'original doit rester en base");
        $this->assertSame('08:30', $toutes[0]->getMoment()->format('H:i'));
        $this->assertSame('Badge oublié le matin', $toutes[1]->getMotif());
        $this->assertSame($original->getId(), $toutes[1]->getCorrige()->getId());

        // Seule la correction est retenue dans les comptes
        $retenus = $this->em->getRepository(Pointage::class)
            ->retenus($salarie, new \DateTimeImmutable('today'), new \DateTimeImmutable('tomorrow'));
        $this->assertCount(1, $retenus);
        $this->assertSame('07:30', $retenus[0]->getMoment()->format('H:i'));
    }

    public function testLeTempsTravailleDeduitLaPause(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);

        foreach ([[Pointage::ARRIVEE, '08:00'], [Pointage::PAUSE_DEBUT, '12:00'], [Pointage::PAUSE_FIN, '13:00'], [Pointage::DEPART, '17:00']] as $i => [$type, $heure]) {
            $pointages->enregistrer($salarie, $type, 'Mikel', "cle-$i", new \DateTimeImmutable("today $heure"));
        }

        // 8 h à 17 h moins une heure de pause = 8 heures
        $minutes = $pointages->minutesTravaillees($salarie, new \DateTimeImmutable('today'), new \DateTimeImmutable('tomorrow'));
        $this->assertSame(480, $minutes);
    }

    public function testUneJourneeSansDepartNInventeAucuneHeure(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);
        $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'cle-1', new \DateTimeImmutable('today 08:00'));

        $this->assertSame(0, $pointages->minutesTravaillees($salarie, new \DateTimeImmutable('today'), new \DateTimeImmutable('tomorrow')));
    }

    public function testLEcartAuContratSeCalculeSurLaSemaine(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);
        $lundi = new \DateTimeImmutable('monday this week');

        foreach ([0, 1, 2, 3, 4] as $jour) {
            $debut = $lundi->modify("+$jour days")->setTime(8, 0);
            $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', "a-$jour", $debut);
            $pointages->enregistrer($salarie, Pointage::DEPART, 'Mikel', "d-$jour", $debut->modify('+8 hours'));
        }

        $semaine = $pointages->semaine($salarie, $lundi);
        $this->assertSame(2400, $semaine['travaillees'], '5 jours de 8 heures');
        $this->assertSame(2100, $semaine['contrat'], '35 heures de contrat');
        $this->assertSame(300, $semaine['ecart'], '5 heures au-delà du contrat');
    }

    public function testLAdminDonneUnCodeEtUnHoraireDeContrat(): void
    {
        $salarie = (new Intervenant())->setPrenom('Nora');
        $this->em->persist($salarie);
        $this->em->flush();

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $this->client->request('GET', '/admin/equipe/'.$salarie->getId());
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Enregistrer', [
            'intervenant[nouveauCode]' => '8520',
            'intervenant[heuresContrat]' => '28',
        ]);

        $apres = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Intervenant::class)->find($salarie->getId());

        $this->assertTrue($apres->peutPointer(), 'le salarié doit pouvoir pointer une fois son code créé');
        $this->assertSame(1680, $apres->getMinutesContrat(), '28 heures de contrat');
        // Le code n'est jamais stocké en clair, même en base
        $this->assertStringNotContainsString('8520', (string) $apres->getCodePointage());
        $this->assertTrue(static::getContainer()->get(CodesPointage::class)->verifier($apres, '8520'));
    }

    public function testLaPageDesHeuresMontreLaSemaineEtSesAlertes(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);
        $lundi = new \DateTimeImmutable('monday this week');

        // Onze heures d'affilée sans pause : deux règles franchies le même jour
        $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'a', $lundi->setTime(7, 0));
        $pointages->enregistrer($salarie, Pointage::DEPART, 'Mikel', 'd', $lundi->setTime(18, 0));

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $page = $this->client->request('GET', '/admin/heures?lundi='.$lundi->format('Y-m-d'));

        $this->assertResponseIsSuccessful();
        $texte = $page->text();
        $this->assertStringContainsString('11 h 00', $texte);
        $this->assertStringContainsString('limite de 10 h par jour', $texte);
        $this->assertStringContainsString('minimum est de 20 minutes', $texte);
    }

    public function testLaCorrectionDepuisLAdminExigeUnMotif(): void
    {
        $salarie = $this->salarie('Mikel');
        $pointages = static::getContainer()->get(Pointages::class);
        $original = $pointages->enregistrer($salarie, Pointage::ARRIVEE, 'Mikel', 'a', new \DateTimeImmutable('monday this week 09:15'));

        $this->client->loginUser($this->utilisateur($this->em, 'ROLE_ADMIN'));
        $lundi = $original->getMoment()->format('Y-m-d');

        $this->client->request('GET', '/admin/heures?lundi='.$lundi);
        $this->client->submitForm('Corriger', ['heure' => '08:00', 'motif' => '']);
        $this->assertStringContainsString('Indiquez le motif', $this->client->followRedirect()->text());
        $this->assertCount(1, $this->em->getRepository(Pointage::class)->findAll(), 'rien ne doit être créé sans motif');

        $this->client->request('GET', '/admin/heures?lundi='.$lundi);
        $this->client->submitForm('Corriger', ['heure' => '08:00', 'motif' => 'Badge oublié']);
        $this->assertStringContainsString('reste visible', $this->client->followRedirect()->text());
        $this->assertCount(2, $this->em->getRepository(Pointage::class)->findAll(), "l'original est conservé");
    }

    private function salarie(string $prenom): Intervenant
    {
        $intervenant = (new Intervenant())->setPrenom($prenom)
            ->setCodePointage(static::getContainer()->get(CodesPointage::class)->hacher(self::CODE));
        $this->em->persist($intervenant);
        $this->em->flush();

        return $intervenant;
    }

    private function activerLaTablette(): void
    {
        $this->client->request('GET', '/atelier/pointage/activer/'.self::SECRET);
        $this->assertResponseRedirects('/atelier/pointage');
    }

    private function pointer(Intervenant $salarie, string $type, string $cle = '', bool $attendreRefus = false): void
    {
        $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/verifier", ['code' => self::CODE]);
        $this->client->followRedirect();

        $this->client->request('POST', "/atelier/pointage/{$salarie->getId()}/enregistrer", [
            'type' => $type,
            'cle' => $cle ?: uniqid('cle', true),
        ]);
        $this->assertResponseRedirects("/atelier/pointage/{$salarie->getId()}/menu");
        $texte = $this->client->followRedirect()->text();

        $this->assertStringContainsString($attendreRefus ? 'déjà enregistré' : 'enregistré à', $texte);
    }
}
