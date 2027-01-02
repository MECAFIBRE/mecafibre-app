<?php

namespace App\Service;

use App\Entity\EvenementTicket;
use App\Entity\Intervention;
use App\Entity\Manutention;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\ProprieteNavire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Relie chaque ticket à la fiche de son navire. En cas de doute, le choix est laissé à l'admin. */
class Rapprochements
{
    private const AUTOMATIQUE = 'Automatique';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NavireRepository $navires,
        private readonly ProprietaireRepository $proprietaires,
        private readonly TicketRepository $tickets,
        private readonly Navires $gestion,
        private readonly ClockInterface $clock,
    ) {
    }

    public function rapprocher(Ticket $ticket, ?Proprietaire $client = null): void
    {
        if ($ticket->isSpam() || '' === Normalisation::texte($ticket->getBateauNom())) {
            return;
        }

        // Navire choisi par l'admin à la création du ticket
        if (null !== $ticket->getNavire()) {
            $this->donnerProprietaire($ticket, $ticket->getNavire(), $client ?? $this->proprietaire($ticket));

            return;
        }

        if (null !== $navire = $this->certain($ticket, $client)) {
            $this->relier($ticket, $navire, self::AUTOMATIQUE, $client);
        } elseif ([] !== $this->candidats($ticket)) {
            $ticket->setNavireAChoisir(true);
            $this->em->flush();
        } else {
            $this->creerNavire($ticket, self::AUTOMATIQUE, $client);
        }
    }

    /** La seule fiche qui correspond sans aucun doute, si elle existe. */
    public function certain(Ticket $ticket, ?Proprietaire $client = null): ?Navire
    {
        $nom = Normalisation::texte($ticket->getBateauNom());
        $candidats = $this->candidats($ticket);
        $immatriculation = Normalisation::texte($ticket->getImmatriculation());
        $certains = '' === $immatriculation ? [] : array_filter($candidats, static fn (Navire $n) => $immatriculation === $n->getImmatriculationComparee());

        if ([] === $certains) {
            $certains = array_filter($candidats, fn (Navire $n) => $nom === $n->getNomCompare()
                && (null === $client ? $this->memeProprietaire($n, $ticket) : \in_array($client, $n->getProprietaires(), true))
                // Deux immatriculations différentes : le client a peut-être changé de bateau en gardant le nom
                && ('' === $immatriculation || '' === $n->getImmatriculationComparee()));
        }

        return 1 === \count($certains) ? reset($certains) : null;
    }

    /** @return list<Navire> Fiches possibles : même immatriculation, nom identique ou proche */
    public function candidats(Ticket $ticket): array
    {
        return $this->navires->ressemblants((string) $ticket->getBateauNom(), (string) $ticket->getImmatriculation());
    }

    public function relier(Ticket $ticket, Navire $navire, string $auteur, ?Proprietaire $client = null): void
    {
        $ancien = $ticket->getNavire();

        if ($ancien === $navire) {
            return;
        }

        $ticket->setNavire($navire);
        $this->em->getRepository(Intervention::class)->findOneBy(['ticket' => $ticket])?->setNavire($navire);
        $this->tracer($ticket, \sprintf('Relié au navire %s', $navire->getNom()), $auteur);
        $proprietaire = $client ?? $this->proprietaire($ticket);

        // Sans l'avis de l'admin, seul un client déjà enregistré devient propriétaire
        if (self::AUTOMATIQUE !== $auteur || null !== $proprietaire->getId()) {
            $this->donnerProprietaire($ticket, $navire, $proprietaire);
        }

        $this->nettoyer($ancien);
    }

    public function creerNavire(Ticket $ticket, string $auteur, ?Proprietaire $client = null): Navire
    {
        $modele = (string) $ticket->getBateauModele();
        $tropLong = mb_strlen($modele) > 120;
        $navire = (new Navire())
            ->setNom((string) $ticket->getBateauNom())
            ->setImmatriculation($ticket->getImmatriculation())
            ->setModele('' === $modele || $tropLong ? null : $modele)
            ->setNotes($tropLong ? $modele : null)
            ->setPlace($ticket->getPlace())
            ->venuDuTicket((int) $ticket->getId());

        $this->gestion->creer($navire, $client ?? $this->proprietaire($ticket), $auteur);
        $this->relier($ticket, $navire, $auteur);

        return $navire;
    }

    /** Un ticket écarté ne garde pas de navire, et n'en laisse pas un vide derrière lui. */
    public function delier(Ticket $ticket): void
    {
        $ancien = $ticket->getNavire();
        $ticket->setNavire(null);
        $this->em->flush();
        $this->nettoyer($ancien);
    }

    /** Supprime une fiche créée par un ticket, jamais vérifiée ni complétée, et qui n'a plus aucun ticket. */
    public function nettoyer(?Navire $navire): void
    {
        if (null === $navire || !$navire->isAVerifier() || !$navire->getPhotos()->isEmpty()
            || \count($navire->getProprietes()) > 1 || $this->tickets->count(['navire' => $navire]) > 0
            || $this->em->getRepository(Intervention::class)->count(['navire' => $navire]) > 0
            || $this->em->getRepository(RappelEntretien::class)->count(['navire' => $navire]) > 0
            || $this->em->getRepository(Manutention::class)->count(['navire' => $navire]) > 0) {
            return;
        }

        $proprietaires = $navire->getProprietaires();
        $this->gestion->supprimer($navire);

        foreach ($proprietaires as $proprietaire) {
            if ($proprietaire->isAVerifier() && 0 === $this->em->getRepository(ProprieteNavire::class)->count(['proprietaire' => $proprietaire])) {
                $this->em->remove($proprietaire);
            }
        }

        $this->em->flush();
    }

    /**
     * Ce que le ticket dit autrement que la fiche. La fiche ne change que si l'admin le demande.
     *
     * @return list<array{code: string, libelle: string, ticket: string, fiche: string, modifiable: bool}>
     */
    public function differences(Ticket $ticket): array
    {
        if (null === $navire = $ticket->getNavire()) {
            return [];
        }

        $proprietaires = $navire->getProprietaires();
        $client = $this->nomsCompares($ticket);
        $telephones = array_filter(array_map(static fn (Proprietaire $p) => $p->getTelephone(), $proprietaires));
        $emails = array_filter(array_map(static fn (Proprietaire $p) => $p->getEmail(), $proprietaires));
        $noms = array_map(static fn (Proprietaire $p) => (string) $p->getNom(), $proprietaires);
        $sonProprietaire = null !== $this->proprietaireDuNavire($ticket, $navire);

        $points = [
            ['nom', 'Nom du bateau', $ticket->getBateauNom(), $navire->getNom(), $navire->getNomCompare() === Normalisation::texte($ticket->getBateauNom()), true],
            ['immatriculation', 'Immatriculation', $ticket->getImmatriculation(), $navire->getImmatriculation(), $navire->getImmatriculationComparee() === Normalisation::texte($ticket->getImmatriculation()), true],
            ['place', 'Place', $ticket->getPlace(), $navire->getPonton().$navire->getPlace(), Normalisation::texte($navire->getPonton().$navire->getPlace()) === Normalisation::texte($ticket->getPlace()), true],
            ['proprietaire', 'Propriétaire', $ticket->getClient(), implode(' et ', $noms), [] !== array_intersect($client, array_map(Normalisation::texte(...), $noms)), [] === $proprietaires],
            ['telephone', 'Téléphone', $ticket->getTelephone(), implode(' et ', $telephones), \in_array(Normalisation::telephone($ticket->getTelephone()), array_map(Normalisation::telephone(...), $telephones), true), $sonProprietaire],
            ['email', 'Email', $ticket->getEmail(), implode(' et ', $emails), \in_array(Normalisation::email($ticket->getEmail()), $emails, true), $sonProprietaire],
        ];
        $differences = [];

        foreach ($points as [$code, $libelle, $duTicket, $deLaFiche, $identique, $modifiable]) {
            if (!$identique && '' !== trim((string) $duTicket)) {
                $differences[] = ['code' => $code, 'libelle' => $libelle, 'ticket' => (string) $duTicket, 'fiche' => (string) $deLaFiche, 'modifiable' => $modifiable];
            }
        }

        return $differences;
    }

    /**
     * Recopie dans les fiches du navire et du propriétaire ce que l'admin a choisi parmi les différences.
     *
     * @param list<string> $codes
     *
     * @return list<string> Ce qui a été changé
     */
    public function mettreAJour(Ticket $ticket, array $codes, string $auteur): array
    {
        $retenues = array_filter($this->differences($ticket), static fn (array $d) => $d['modifiable'] && \in_array($d['code'], $codes, true));

        if ([] === $retenues || null === $navire = $ticket->getNavire()) {
            return [];
        }

        $proprietaire = $this->proprietaireDuNavire($ticket, $navire);

        foreach ($retenues as ['code' => $code, 'ticket' => $valeur]) {
            match ($code) {
                'nom' => $navire->setNom($valeur),
                'immatriculation' => $navire->setImmatriculation($valeur),
                'place' => $this->placer($navire, $valeur),
                'proprietaire' => $this->rattacher($navire, $this->proprietaire($ticket)),
                'telephone' => $proprietaire?->setTelephone($valeur),
                'email' => $proprietaire?->setEmail($valeur),
                default => null,
            };
        }

        $libelles = array_values(array_map(static fn (array $d) => mb_strtolower($d['libelle']), $retenues));
        $this->tracer($ticket, \sprintf('Fiche mise à jour : %s', implode(', ', $libelles)), $auteur);

        return $libelles;
    }

    /** « B12 » se range en ponton B, place 12, quand la fiche sépare les deux. */
    private function placer(Navire $navire, string $place): void
    {
        $separee = null !== $navire->getPonton() && preg_match('/^\s*([a-z]+)[\s-]*(\d.*)$/i', $place, $morceaux);
        $navire->setPonton($separee ? $morceaux[1] : null)->setPlace($separee ? $morceaux[2] : $place);
    }

    /** Ne remplace jamais un propriétaire, et ne fait pas revenir celui qui a quitté le navire. */
    private function donnerProprietaire(Ticket $ticket, Navire $navire, Proprietaire $proprietaire): void
    {
        $connus = $navire->getProprietes()->map(static fn (ProprieteNavire $p) => $p->getProprietaire());

        if ([] !== $navire->getProprietaires() || '' === trim($ticket->getClient()) || $connus->contains($proprietaire)) {
            return;
        }

        $this->rattacher($navire, $proprietaire);
    }

    private function rattacher(Navire $navire, Proprietaire $proprietaire): void
    {
        if (null === $proprietaire->getId()) {
            $proprietaire->setAVerifier($navire->isAVerifier());
        }

        $this->gestion->rattacher($navire, $proprietaire);
    }

    /** Le propriétaire actuel dont parle le ticket : même nom, sinon mêmes coordonnées. */
    private function proprietaireDuNavire(Ticket $ticket, Navire $navire): ?Proprietaire
    {
        $noms = $this->nomsCompares($ticket);

        foreach ($navire->getProprietaires() as $proprietaire) {
            if (\in_array($proprietaire->getNomCompare(), $noms, true)) {
                return $proprietaire;
            }
        }

        foreach ($navire->getProprietaires() as $proprietaire) {
            if ($this->memesCoordonnees($proprietaire, $ticket)) {
                return $proprietaire;
            }
        }

        return null;
    }

    private function memeProprietaire(Navire $navire, Ticket $ticket): bool
    {
        $noms = $this->nomsComplets($ticket);

        foreach ($navire->getProprietaires() as $proprietaire) {
            if ($this->memesCoordonnees($proprietaire, $ticket) || \in_array($proprietaire->getNomCompare(), $noms, true)) {
                return true;
            }
        }

        return false;
    }

    private function memesCoordonnees(Proprietaire $proprietaire, Ticket $ticket): bool
    {
        $telephone = Normalisation::telephone($ticket->getTelephone());
        $email = Normalisation::email($ticket->getEmail());

        return ('' !== $telephone && $telephone === $proprietaire->getTelephoneCompare()) || ('' !== $email && $email === $proprietaire->getEmail());
    }

    private function proprietaire(Ticket $ticket): Proprietaire
    {
        $connus = $this->proprietaires->memesCoordonnees($ticket->getTelephone(), $ticket->getEmail());
        $noms = $this->nomsCompares($ticket);

        foreach ($connus as $connu) {
            if (\in_array(Normalisation::texte($connu->getNom()), $noms, true)) {
                return $connu;
            }
        }

        if (1 === \count($connus)) {
            return $connus[0];
        }

        // Une fiche au même nom, sans téléphone ni email, ne contredit pas le ticket
        $sansCoordonnees = [] === $connus ? $this->proprietaires->findBy(['nomCompare' => $noms, 'telephoneCompare' => '', 'email' => null], limit: 2) : [];

        if (1 === \count($sansCoordonnees)) {
            return $sansCoordonnees[0];
        }

        // Un client qui écrit d'une autre adresse ou d'un autre numéro : même prénom et même nom, une seule fiche possible
        $homonymes = [] === $connus && [] !== $this->nomsComplets($ticket) ? $this->proprietaires->findBy(['nomCompare' => $this->nomsComplets($ticket)], limit: 2) : [];

        if (1 === \count($homonymes)) {
            return $homonymes[0];
        }

        return (new Proprietaire())->setNom(mb_substr($ticket->getClient(), 0, 160))
            ->setTelephone($ticket->getTelephone())->setEmail($ticket->getEmail())->setAVerifier(true);
    }

    /** @return list<string> « Prénom Nom » et « Nom Prénom » */
    private function nomsCompares(Ticket $ticket): array
    {
        return [Normalisation::texte($ticket->getPrenom().$ticket->getNom()), Normalisation::texte($ticket->getNom().$ticket->getPrenom())];
    }

    /** @return list<string> Vide sans prénom ou sans nom : un nom de famille seul ne désigne pas une personne */
    private function nomsComplets(Ticket $ticket): array
    {
        return '' === Normalisation::texte($ticket->getPrenom()) || '' === Normalisation::texte($ticket->getNom()) ? [] : $this->nomsCompares($ticket);
    }

    private function tracer(Ticket $ticket, string $libelle, string $auteur): void
    {
        $ticket->getEvenements()->add(new EvenementTicket($ticket, $libelle, $auteur, $this->clock->now()));
        $this->em->flush();
    }
}
