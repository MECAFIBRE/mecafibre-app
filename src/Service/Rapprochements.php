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
        if ($ticket->isSpam() || null !== $ticket->getNavire() || '' === Normalisation::texte($ticket->getBateauNom())) {
            return;
        }

        if (null !== $navire = $this->certain($ticket, $client)) {
            $this->relier($ticket, $navire, self::AUTOMATIQUE);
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

    public function relier(Ticket $ticket, Navire $navire, string $auteur): void
    {
        $ancien = $ticket->getNavire();

        if ($ancien === $navire) {
            return;
        }

        $ticket->setNavire($navire);
        $this->em->getRepository(Intervention::class)->findOneBy(['ticket' => $ticket])?->setNavire($navire);
        $this->tracer($ticket, \sprintf('Relié au navire %s', $navire->getNom()), $auteur);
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
     * Ce que le ticket dit autrement que la fiche. La fiche n'est jamais modifiée par un ticket.
     *
     * @return list<array{libelle: string, ticket: string, fiche: string}>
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

        $points = [
            ['Nom du bateau', $ticket->getBateauNom(), $navire->getNom(), $navire->getNomCompare() === Normalisation::texte($ticket->getBateauNom())],
            ['Immatriculation', $ticket->getImmatriculation(), $navire->getImmatriculation(), $navire->getImmatriculationComparee() === Normalisation::texte($ticket->getImmatriculation())],
            ['Place', $ticket->getPlace(), $navire->getPonton().$navire->getPlace(), Normalisation::texte($navire->getPonton().$navire->getPlace()) === Normalisation::texte($ticket->getPlace())],
            ['Propriétaire', $ticket->getClient(), implode(' et ', $noms), [] !== array_intersect($client, array_map(Normalisation::texte(...), $noms))],
            ['Téléphone', $ticket->getTelephone(), implode(' et ', $telephones), \in_array(Normalisation::telephone($ticket->getTelephone()), array_map(Normalisation::telephone(...), $telephones), true)],
            ['Email', $ticket->getEmail(), implode(' et ', $emails), \in_array(Normalisation::email($ticket->getEmail()), $emails, true)],
        ];
        $differences = [];

        foreach ($points as [$libelle, $duTicket, $deLaFiche, $identique]) {
            if (!$identique && '' !== trim((string) $duTicket)) {
                $differences[] = ['libelle' => $libelle, 'ticket' => (string) $duTicket, 'fiche' => (string) $deLaFiche];
            }
        }

        return $differences;
    }

    private function memeProprietaire(Navire $navire, Ticket $ticket): bool
    {
        $telephone = Normalisation::telephone($ticket->getTelephone());
        $email = Normalisation::email($ticket->getEmail());

        foreach ($navire->getProprietaires() as $proprietaire) {
            if (('' !== $telephone && $telephone === $proprietaire->getTelephoneCompare()) || ('' !== $email && $email === $proprietaire->getEmail())) {
                return true;
            }
        }

        return false;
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

        return (new Proprietaire())->setNom(mb_substr($ticket->getClient(), 0, 160))
            ->setTelephone($ticket->getTelephone())->setEmail($ticket->getEmail())->setAVerifier(true);
    }

    /** @return list<string> « Prénom Nom » et « Nom Prénom » */
    private function nomsCompares(Ticket $ticket): array
    {
        return [Normalisation::texte($ticket->getPrenom().$ticket->getNom()), Normalisation::texte($ticket->getNom().$ticket->getPrenom())];
    }

    private function tracer(Ticket $ticket, string $libelle, string $auteur): void
    {
        $ticket->getEvenements()->add(new EvenementTicket($ticket, $libelle, $auteur, $this->clock->now()));
        $this->em->flush();
    }
}
