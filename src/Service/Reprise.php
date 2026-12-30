<?php

namespace App\Service;

use App\Entity\Navire;
use App\Entity\Ticket;
use App\Repository\NavireRepository;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Range les tickets d'avant les fiches navires. Rien ne se fait sans le choix de l'admin. */
class Reprise
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TicketRepository $tickets,
        private readonly NavireRepository $navires,
        private readonly Rapprochements $rapprochements,
    ) {
    }

    /**
     * Un groupe par bateau. Le choix proposé est vide en cas de doute.
     *
     * @return list<array{cle: string, tickets: non-empty-list<Ticket>, candidats: list<Navire>, propose: string, ressemble: bool}>
     */
    public function groupes(): array
    {
        $groupes = [];

        foreach ($this->tickets->sansNavire() as $ticket) {
            $rang = array_find_key($groupes, fn (array $groupe) => array_any($groupe, fn (Ticket $autre) => $this->memeBateau($ticket, $autre)));

            if (null === $rang) {
                $groupes[] = [$ticket];
            } else {
                $groupes[$rang][] = $ticket;
            }
        }

        $resultat = [];

        foreach ($groupes as $i => $groupe) {
            $candidats = [];
            $certains = [];

            foreach ($groupe as $ticket) {
                foreach ($this->rapprochements->candidats($ticket) as $navire) {
                    $candidats[$navire->getId()] = $navire;
                }

                if ($navire = $this->rapprochements->certain($ticket)) {
                    $certains[$navire->getId()] = $navire;
                }
            }

            $ressemble = array_any($groupes, fn (array $autre, int $j) => $i !== $j && $this->ressemblent($groupe, $autre));
            $resultat[] = [
                'cle' => implode('-', array_map(static fn (Ticket $t) => $t->getId(), $groupe)),
                'tickets' => $groupe,
                'candidats' => array_values($candidats),
                'propose' => match (true) {
                    1 === \count($certains) => (string) array_key_first($certains),
                    [] !== $candidats || $ressemble => '',
                    default => 'nouveau',
                },
                'ressemble' => $ressemble,
            ];
        }

        return $resultat;
    }

    /**
     * @param array<string, string> $choix Par clé de groupe : « nouveau », le numéro d'une fiche, ou vide pour décider plus tard
     *
     * @return int Nombre de tickets rangés
     */
    public function appliquer(array $choix, string $auteur): int
    {
        return $this->em->wrapInTransaction(function () use ($choix, $auteur): int {
            $nombre = 0;

            foreach ($choix as $cle => $reponse) {
                $navire = ctype_digit($reponse) ? $this->navires->find((int) $reponse) : null;

                if (null === $navire && 'nouveau' !== $reponse) {
                    continue;
                }

                // La page a pu rester ouverte : un ticket relié entre-temps n'est plus touché
                $tickets = $this->tickets->findBy(['id' => explode('-', (string) $cle), 'navire' => null, 'spam' => false], ['recuLe' => 'ASC']);

                if ([] === $tickets) {
                    continue;
                }

                if (null === $navire) {
                    // Le ticket le plus récent a les coordonnées et la place les plus à jour
                    $navire = $this->rapprochements->creerNavire(end($tickets), $auteur);
                    $navire->verifier();
                }

                foreach ($tickets as $ticket) {
                    $this->rapprochements->relier($ticket, $navire, $auteur);

                    if (Ticket::STATUT_TERMINE === $ticket->getStatut()) {
                        $ticket->setSansIntervention(true);
                    }

                    ++$nombre;
                }
            }

            return $nombre;
        });
    }

    private function memeBateau(Ticket $a, Ticket $b): bool
    {
        [$ia, $ib] = [Normalisation::texte($a->getImmatriculation()), Normalisation::texte($b->getImmatriculation())];

        if ('' !== $ia && '' !== $ib) {
            return $ia === $ib;
        }

        $telephone = Normalisation::telephone($a->getTelephone());
        $email = Normalisation::email($a->getEmail());

        return Normalisation::texte($a->getBateauNom()) === Normalisation::texte($b->getBateauNom())
            && (('' !== $telephone && $telephone === Normalisation::telephone($b->getTelephone())) || ('' !== $email && $email === Normalisation::email($b->getEmail())));
    }

    /**
     * @param list<Ticket> $a
     * @param list<Ticket> $b
     */
    private function ressemblent(array $a, array $b): bool
    {
        return array_any($a, static fn (Ticket $x) => array_any($b, static fn (Ticket $y) => Normalisation::nomsProches(Normalisation::texte($x->getBateauNom()), Normalisation::texte($y->getBateauNom()))));
    }
}
