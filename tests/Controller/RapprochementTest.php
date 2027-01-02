<?php

namespace App\Tests\Controller;

use App\Entity\Navire;
use App\Entity\NoteTicket;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use App\Service\Navires;
use App\Tests\BaseDeDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class RapprochementTest extends WebTestCase
{
    use BaseDeDonneesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->viderLaBase();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testUnTicketDuSiteCreeUneFicheAVerifier(): void
    {
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893', 'modele' => 'Vedette 7 m']);
        $navire = $ticket->getNavire();

        $this->assertTrue($navire->isAVerifier());
        $this->assertSame(['Mouette', 'ST C30893', 'Vedette 7 m', 'I49', $ticket->getId()], [$navire->getNom(), $navire->getImmatriculation(), $navire->getModele(), $navire->getPlace(), $navire->getTicketOrigine()]);
        $this->assertSame('Alix Fictif', $navire->getProprietaires()[0]->getNom());

        $this->connecter();
        $page = $this->client->request('GET', '/admin/navires');
        $this->assertStringContainsString('Fiches à vérifier', $page->text());
        $this->assertSame('1 à traiter', $page->filter('nav a[aria-current] .pastille')->text());

        $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $this->client->submitForm("C'est vérifié");
        $this->assertStringNotContainsString('Fiche à vérifier', $this->client->followRedirect()->text());
    }

    public function testUnNouveauTicketSeRelieAuNavireChoisi(): void
    {
        $this->connecter();
        $this->client->request('GET', '/admin/tickets/nouveau');
        $this->assertSelectorNotExists('#choix-navire');

        $navire = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893'])->getNavire();
        // Un bateau de même nom ne gêne pas : le choix de l'admin décide
        $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C11111', 'prenom' => 'Sacha', 'telephone' => '06 39 98 00 02', 'email' => 'sacha@example.com']);

        $this->client->request('GET', '/admin/navires/'.$navire->getId());
        $this->client->clickLink('Nouveau ticket');
        $this->assertSelectorExists('#choix-navire option[selected][value="'.$navire->getId().'"]');
        $this->assertInputValueSame('ticket[bateauNom]', 'Mouette');
        $this->assertInputValueSame('ticket[place]', 'I49');
        $this->assertInputValueSame('ticket[prenom]', 'Alix');

        // Une erreur de saisie garde le navire choisi
        $this->client->submitForm('Enregistrer', ['ticket[type]' => 'mecanique', 'ticket[description]' => '']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('#choix-navire option[selected][value="'.$navire->getId().'"]');
        $this->client->submitForm('Enregistrer', ['ticket[description]' => 'Vidange.', 'ticket[telephone]' => '06 39 98 00 09']);
        $this->assertStringContainsString('relié au navire Mouette', $this->client->followRedirect()->text());

        $ticket = $this->em()->getRepository(Ticket::class)->findOneBy(['description' => 'Vidange.']);
        $this->assertSame($navire->getId(), $ticket->getNavire()->getId());

        $this->client->request('GET', '/admin/tickets/nouveau?navire=');
        $this->assertResponseIsSuccessful();
        $this->assertInputValueSame('ticket[bateauNom]', '');
    }

    public function testUnClientConnuRemplitLeTicket(): void
    {
        $navire = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893'])->getNavire()->getId();
        $alix = $this->em()->find(Navire::class, $navire)->getProprietaires()[0];
        $this->em()->persist($societe = (new Proprietaire())->setNom('NAUTIFICTIF'));
        $this->em()->flush();
        $this->connecter();

        // Son seul bateau vient avec lui
        $this->client->request('GET', '/admin/navires/proprietaires/'.$alix->getId());
        $this->client->clickLink('Nouveau ticket');
        $this->assertInputValueSame('ticket[prenom]', 'Alix');
        $this->assertInputValueSame('ticket[nom]', 'Fictif');
        $this->assertInputValueSame('ticket[telephone]', '06 39 98 00 01');
        $this->assertInputValueSame('ticket[bateauNom]', 'Mouette');
        $this->assertSelectorExists('#choix-navire option[selected][value="'.$navire.'"]');

        // Un autre bateau que le sien : le client reste
        $page = $this->client->request('GET', '/admin/tickets/nouveau?client='.$alix->getId().'&navire=');
        $this->assertInputValueSame('ticket[prenom]', 'Alix');
        $this->assertInputValueSame('ticket[bateauNom]', '');
        $this->assertCount(3, $page->filter('#choix-client option'));

        // Une société sans téléphone ni bateau : le bateau saisi lui revient, sans seconde fiche
        $this->client->request('GET', '/admin/tickets/nouveau?client='.$societe->getId());
        $this->assertInputValueSame('ticket[nom]', 'NAUTIFICTIF');
        $this->client->submitForm('Enregistrer', ['ticket[bateauNom]' => 'Grand Large', 'ticket[place]' => 'B12', 'ticket[type]' => 'mecanique', 'ticket[description]' => 'Vidange.']);
        $this->assertResponseRedirects();
        $ticket = $this->em()->getRepository(Ticket::class)->findOneBy(['description' => 'Vidange.']);
        $this->assertSame($societe->getId(), $ticket->getNavire()->getProprietaires()[0]->getId());
        $this->assertSame(2, $this->nombre(Proprietaire::class));
    }

    public function testDeuxTicketsDuMemeBateauDonnentUneFiche(): void
    {
        // Même immatriculation écrite autrement, puis même nom et même téléphone
        $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893']);
        $this->envoyer(['bateau' => 'La Mouette', 'immatriculation' => 'st-c30893', 'telephone' => '06 39 98 00 09', 'email' => 'autre@example.com']);
        $dernier = $this->envoyer(['bateau' => 'MOUETTE', 'telephone' => '+33 6 39 98 00 01', 'email' => 'nouveau@example.com']);

        $this->assertSame(1, $this->nombre(Navire::class));
        $this->assertSame(1, $this->nombre(Proprietaire::class));
        $this->assertCount(3, $this->em()->getRepository(Ticket::class)->pourNavire($dernier->getNavire()));
    }

    public function testMemeNomEtAutreProprietaireLaisseChoisir(): void
    {
        $premier = $this->envoyer(['bateau' => 'Mouette'])->getNavire()->getId();
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'prenom' => 'Sacha', 'telephone' => '06 39 98 00 02', 'email' => 'sacha@example.com']);

        $this->assertNull($ticket->getNavire());
        $this->assertTrue($ticket->isNavireAChoisir());
        $this->assertSame(1, $this->nombre(Navire::class));

        $this->connecter();
        $page = $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->assertStringContainsString('Alix Fictif', $page->filter('.candidat')->text());
        $this->client->submitForm('Créer une nouvelle fiche');

        $ticket = $this->relire($ticket);
        $this->assertNotSame($premier, $ticket->getNavire()->getId());
        $this->assertSame('Sacha Fictif', $ticket->getNavire()->getProprietaires()[0]->getNom());
        $this->assertFalse($ticket->isNavireAChoisir());
    }

    public function testUnNomProcheOuUneAutreImmatriculationLaisseChoisir(): void
    {
        $navire = $this->envoyer(['bateau' => 'Belle Étoile', 'immatriculation' => 'ST C00001'])->getNavire();

        foreach ([['bateau' => 'Belle Etoille'], ['bateau' => 'Belle Étoile', 'immatriculation' => 'ST C00002']] as $saisie) {
            $ticket = $this->envoyer($saisie);
            $this->assertTrue($ticket->isNavireAChoisir(), $saisie['bateau']);
        }

        $this->connecter();
        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Oui, relier');
        $this->assertSame($navire->getId(), $this->relire($ticket)->getNavire()->getId());
    }

    public function testUneInformationValideeNEstJamaisRemplacee(): void
    {
        $navire = (new Navire())->setNom('Mouette')->setImmatriculation('ST C30893')->setPonton('I')->setPlace('49');
        static::getContainer()->get(Navires::class)->creer($navire, (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01'), 'Compte test');
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'STC30893', 'place' => 'B12', 'telephone' => '06 39 98 00 07']);

        $relu = $ticket->getNavire();
        $this->assertSame(['I', '49', '06 39 98 00 01'], [$relu->getPonton(), $relu->getPlace(), $relu->getProprietaires()[0]->getTelephone()]);
        $this->assertFalse($relu->isAVerifier());

        $this->connecter();
        $texte = $this->client->request('GET', '/admin/tickets/'.$ticket->getId())->filter('#navire .ressemblance')->text();
        $this->assertStringContainsString('« B12 » dans le ticket, « I49 » dans la fiche', $texte);
        $this->assertStringContainsString('06 39 98 00 07', $texte);
        $this->assertStringNotContainsString('Immatriculation', $texte, 'même immatriculation, écrite sans espace');
        $this->assertStringNotContainsString('Propriétaire', $texte);
    }

    public function testLAdminReporteLeTicketDansLaFiche(): void
    {
        $navire = (new Navire())->setNom('Mouette')->setImmatriculation('ST C30893')->setPonton('I')->setPlace('49');
        static::getContainer()->get(Navires::class)->creer($navire, (new Proprietaire())->setNom('Alix Fictif')->setTelephone('06 39 98 00 01'), 'Compte test');
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'STC30893', 'place' => 'B12', 'telephone' => '06 39 98 00 07']);

        // Ce qui manque est coché d'avance, ce qui serait remplacé ne l'est pas
        $this->connecter();
        $page = $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->assertSame(['email'], $page->filter('.a-reporter input[checked]')->extract(['value']));
        $this->client->submitForm('Mettre à jour la fiche');
        $this->assertStringContainsString('Fiche mise à jour : email.', $this->client->followRedirect()->text());
        $relu = $this->relire($ticket)->getNavire();
        $this->assertSame(['alix@example.com', '06 39 98 00 01', 'I', '49'], [$relu->getProprietaires()[0]->getEmail(), $relu->getProprietaires()[0]->getTelephone(), $relu->getPonton(), $relu->getPlace()]);

        $jeton = $this->client->getCrawler()->filter('.ressemblance input[name=_token]')->attr('value');
        $this->client->request('POST', '/admin/tickets/'.$ticket->getId().'/fiche', ['_token' => $jeton, 'champs' => ['telephone', 'place', 'inconnu']], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertSelectorNotExists('#navire .ressemblance', $this->client->followRedirect()->text());
        $relu = $this->relire($ticket)->getNavire();
        $this->assertSame(['06 39 98 00 07', 'B', '12'], [$relu->getProprietaires()[0]->getTelephone(), $relu->getPonton(), $relu->getPlace()]);
    }

    public function testLesCoordonneesDUnAutreNeRemplacentPasCellesDuProprietaire(): void
    {
        $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893']);
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893', 'prenom' => 'Sacha', 'telephone' => '06 39 98 00 02', 'email' => 'sacha@example.com']);

        $this->connecter();
        $page = $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->assertStringContainsString('Sacha Fictif', $page->filter('#navire .ressemblance')->text());
        $this->assertSelectorNotExists('.a-reporter');
    }

    public function testUnClientConnuQuiEcritDUneAutreAdresseGardeSaFiche(): void
    {
        // Fiche importée : un email, pas de téléphone ni de bateau
        $this->em()->persist($alix = (new Proprietaire())->setNom('FICTIF Alix')->setEmail('ancien@example.com'));
        $this->em()->flush();

        $ticket = $this->envoyer(['bateau' => 'Mouette']);
        $this->assertSame($alix->getId(), $ticket->getNavire()->getProprietaires()[0]->getId());
        $this->assertSame('ancien@example.com', $ticket->getNavire()->getProprietaires()[0]->getEmail(), "rien n'est remplacé sans l'admin");

        // Deux clients du même nom : impossible de savoir lequel
        $this->em()->persist((new Proprietaire())->setNom('Alix Fictif')->setEmail('autre@example.com'));
        $this->em()->flush();
        $this->envoyer(['bateau' => 'Grand Large']);
        $this->assertSame(3, $this->nombre(Proprietaire::class));
    }

    public function testUnNavireSansProprietaireLeRecoitDuTicket(): void
    {
        $this->em()->persist($navire = (new Navire())->setNom('Mouette')->setImmatriculation('ST C30893'));
        $this->em()->flush();
        $id = $navire->getId();

        // Une personne inconnue, depuis le site : l'admin décide
        $ticket = $this->envoyer(['bateau' => 'Mouette', 'immatriculation' => 'ST C30893']);
        $this->assertSame([$id, []], [$ticket->getNavire()->getId(), $ticket->getNavire()->getProprietaires()]);
        $this->connecter();
        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Mettre à jour la fiche');
        $proprietaire = $this->relire($ticket)->getNavire()->getProprietaires()[0];
        $this->assertSame(['Alix Fictif', '06 39 98 00 01', 'alix@example.com', false], [$proprietaire->getNom(), $proprietaire->getTelephone(), $proprietaire->getEmail(), $proprietaire->isAVerifier()]);

        // Un client déjà enregistré : le lien se fait seul
        $this->em()->persist((new Navire())->setNom('Grand Large')->setImmatriculation('ST C00009'));
        $this->em()->flush();
        $ticket = $this->envoyer(['bateau' => 'Grand Large', 'immatriculation' => 'ST C00009']);
        $this->assertSame($proprietaire->getId(), $ticket->getNavire()->getProprietaires()[0]->getId());

        // Parti du navire, il n'y revient pas tout seul
        $navire = $ticket->getNavire();
        static::getContainer()->get(Navires::class)->detacher($navire->getProprietes()->first(), new \DateTimeImmutable());
        $ticket = $this->envoyer(['bateau' => 'Grand Large', 'immatriculation' => 'ST C00009']);
        $this->assertSame([], $ticket->getNavire()->getProprietaires());
    }

    public function testLaReponseAuClientNeReveleRien(): void
    {
        $textes = [];

        foreach (['06 39 98 00 01', '06 39 98 00 01', '06 39 98 00 02'] as $telephone) {
            $ticket = $this->envoyer(['bateau' => 'Mouette', 'telephone' => $telephone, 'email' => 'alix'.substr($telephone, -1).'@example.com']);
            $this->assertResponseRedirects('/suivi/'.$ticket->getJeton());
            $textes[] = str_replace('Demande '.$ticket->getId(), 'Demande', $this->client->followRedirect()->filter('main')->text());
        }

        $this->assertCount(1, array_unique($textes), 'bateau nouveau, connu ou en doute : même page');
    }

    public function testUnSpamOuUnTicketSupprimeNeLaissePasDeFicheVide(): void
    {
        $this->connecter();

        foreach (['Marquer comme spam', 'Supprimer le ticket'] as $bouton) {
            $ticket = $this->envoyer(['bateau' => 'Mouette']);
            $this->assertSame(1, $this->nombre(Navire::class));
            $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
            $this->client->submitForm($bouton);
            $this->assertResponseRedirects();
            $this->assertSame([0, 0], [$this->nombre(Navire::class), $this->nombre(Proprietaire::class)], $bouton);
        }

        $this->assertStringNotContainsString('Mouette', $this->client->request('GET', '/admin/tickets')->filter('.lignes')->text());
        $page = $this->client->request('GET', '/admin/tickets?statut=spam');
        $this->client->click($page->filter('.ligne')->link());
        $this->client->submitForm("Ce n'est pas un spam");
        $this->assertSame(1, $this->nombre(Navire::class), 'le ticket retrouve une fiche');
    }

    public function testUneFicheUtileSurvitAuSpam(): void
    {
        $premier = $this->envoyer(['bateau' => 'Mouette']);
        $second = $this->envoyer(['bateau' => 'Mouette']);
        $this->connecter();
        $this->client->request('GET', '/admin/tickets/'.$premier->getId());
        $this->client->submitForm('Marquer comme spam');
        $this->assertSame(1, $this->nombre(Navire::class), 'un autre ticket utilise la fiche');

        $this->client->request('GET', '/admin/navires/'.$second->getNavire()->getId());
        $this->client->submitForm("C'est vérifié");
        $this->client->request('GET', '/admin/tickets/'.$second->getId());
        $this->client->submitForm('Supprimer le ticket');
        $this->assertSame(1, $this->nombre(Navire::class), 'une fiche vérifiée est gardée');
    }

    public function testUneDemandeSansBateauNeCreeAucuneFiche(): void
    {
        $this->client->request('GET', '/contact');
        $this->client->submitForm('Envoyer la demande', $this->champs(['genre' => 'conseil', 'bateau' => '', 'place' => '']));
        $this->assertResponseRedirects('/contact/merci');
        $this->envoyer(['bateau' => '---']);
        $this->assertSame(0, $this->nombre(Navire::class));
    }

    public function testUnAncienTicketSeRelieALaMain(): void
    {
        // Enregistré sans passer par la réception, comme les tickets d'avant cette rubrique
        $ticket = $this->ticket($this->em(), 'Jecrhys');
        $this->connecter();
        $this->client->request('GET', '/admin/tickets/'.$ticket->getId().'/modifier');
        $this->client->submitForm('Enregistrer');
        $this->assertSame(0, $this->nombre(Navire::class), 'rien ne se crée sans demande');

        $this->client->followRedirect();
        $this->client->submitForm('Créer une nouvelle fiche');
        $page = $this->client->followRedirect();
        $this->assertSame(1, $this->nombre(Navire::class));

        $this->client->click($page->filter('#navire a')->link());
        $this->client->submitForm('Supprimer le navire');
        $this->assertNull($this->relire($ticket)->getNavire(), 'le ticket reste, sans navire');
    }

    public function testSupprimerUnTicketEffaceSesNotes(): void
    {
        $ticket = $this->envoyer(['bateau' => 'Mouette']);
        $this->connecter();
        $this->client->request('GET', '/admin/tickets/'.$ticket->getId());
        $this->client->submitForm('Ajouter', ['texte' => 'À rappeler']);
        $this->client->followRedirect();
        $this->client->submitForm('Supprimer le ticket');
        $this->assertSame([0, 0], [$this->nombre(Ticket::class), $this->nombre(NoteTicket::class)]);
    }

    /** @param array<string, string> $saisie */
    private function envoyer(array $saisie): Ticket
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->client->request('GET', '/contact');
        $this->client->submitForm('Envoyer la demande', $this->champs($saisie));
        $this->assertResponseRedirects();

        return $this->em()->getRepository(Ticket::class)->findOneBy([], ['id' => 'DESC']) ?? throw new \LogicException('Aucun ticket.');
    }

    /**
     * @param array<string, string> $saisie
     *
     * @return array<string, string>
     */
    private function champs(array $saisie): array
    {
        $champs = [];

        foreach ($saisie + ['place' => 'I49', 'prenom' => 'Alix', 'nom' => 'Fictif', 'telephone' => '06 39 98 00 01', 'email' => 'alix@example.com', 'message' => 'Le moteur cale.', 'accord' => '1'] as $nom => $valeur) {
            $champs["contact[$nom]"] = $valeur;
        }

        return $champs;
    }

    private function connecter(): void
    {
        $this->client->loginUser($this->utilisateur($this->em(), 'ROLE_ADMIN'));
    }

    private function relire(Ticket $ticket): Ticket
    {
        $this->em()->clear();

        return $this->em()->find(Ticket::class, $ticket->getId());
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
