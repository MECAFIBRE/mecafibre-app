<?php

namespace App\Service;

use App\Entity\Proprietaire;
use App\Entity\ProprieteNavire;
use App\Entity\Reglage;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Efface les coordonnées d'un ancien propriétaire après un délai. L'historique du navire reste. */
class AnciensProprietaires
{
    public const ANNEES_MAX = 10;
    private const REGLAGE = 'anciens_proprietaires_annees';
    private const ANNEES = 5;

    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock)
    {
    }

    public function annees(): int
    {
        return (int) ($this->em->find(Reglage::class, self::REGLAGE)?->getValeur() ?? self::ANNEES);
    }

    public function regler(int $annees): void
    {
        $reglage = $this->em->find(Reglage::class, self::REGLAGE) ?? new Reglage(self::REGLAGE, '');
        $this->em->persist($reglage->setValeur((string) $annees));
        $this->em->flush();
    }

    /** Date d'effacement prévue. Rien n'est prévu tant que la personne possède un navire, ou s'il n'y a rien à effacer. */
    public function echeance(Proprietaire $proprietaire): ?\DateTimeImmutable
    {
        $fins = $proprietaire->getProprietes()->map(static fn (ProprieteNavire $propriete) => $propriete->getJusqua())->toArray();

        if ([] === $fins || \in_array(null, $fins, true) || !$proprietaire->aDesCoordonnees()) {
            return null;
        }

        return max($fins)->modify(\sprintf('+%d years', $this->annees()));
    }

    /** @return int Nombre de propriétaires dont les coordonnées viennent d'être effacées */
    public function effacer(): int
    {
        $maintenant = $this->clock->now();
        $nombre = 0;

        foreach ($this->em->getRepository(Proprietaire::class)->findAll() as $proprietaire) {
            $echeance = $this->echeance($proprietaire);

            if (null === $echeance || $echeance > $maintenant) {
                continue;
            }

            $this->effacerDesTickets($proprietaire, $maintenant->modify(\sprintf('-%d years', $this->annees())));
            $proprietaire->effacerCoordonnees($maintenant);
            ++$nombre;
        }

        $this->em->flush();

        return $nombre;
    }

    /** Les mêmes coordonnées sont aussi dans ses anciens tickets. */
    private function effacerDesTickets(Proprietaire $proprietaire, \DateTimeImmutable $avant): void
    {
        $telephone = $proprietaire->getTelephoneCompare();
        $email = Normalisation::email($proprietaire->getEmail());

        foreach ($this->em->getRepository(Ticket::class)->findBy(['statut' => Ticket::STATUT_TERMINE]) as $ticket) {
            $memePersonne = ('' !== $telephone && $telephone === Normalisation::telephone($ticket->getTelephone()))
                || ('' !== $email && $email === Normalisation::email($ticket->getEmail()));

            if ($memePersonne && ($ticket->getTermineLe() ?? $ticket->getRecuLe()) <= $avant) {
                $ticket->setTelephone('')->setEmail(null);
            }
        }
    }
}
