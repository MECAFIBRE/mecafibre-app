<?php

namespace App\Repository;

use App\Entity\Intervenant;
use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /** @return array{tickets: list<Ticket>, total: int} */
    public function rechercher(string $statut, string $recherche, string $tri, int $page): array
    {
        $qb = 'spam' === $statut ? $this->createQueryBuilder('t')->andWhere('t.spam = true') : $this->visibles();

        if ('spam' === $statut) {
            // Tous les statuts
        } elseif ('ouverts' === $statut) {
            $qb->andWhere('t.statut != :termine')->setParameter('termine', Ticket::STATUT_TERMINE);
        } else {
            $qb->andWhere('t.statut = :statut')->setParameter('statut', $statut);
        }

        foreach (preg_split('/\s+/', mb_strtolower($recherche), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $i => $mot) {
            $champs = ['bateauNom', 'immatriculation', 'place', 'nom', 'prenom', 'telephone', 'description'];
            $conditions = array_map(static fn (string $champ) => "LOWER(t.$champ) LIKE :mot$i", $champs);

            if (ctype_digit($mot) && \strlen($mot) < 10) {
                $conditions[] = "t.id = :numero$i";
                $qb->setParameter("numero$i", (int) $mot);
            }

            $qb->andWhere(implode(' OR ', $conditions))->setParameter("mot$i", '%'.str_replace(['%', '_'], '', $mot).'%');
        }

        $total = (int) (clone $qb)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();

        match ($tri) {
            'recents' => $qb->orderBy('t.recuLe', 'DESC'),
            'place' => $qb->orderBy('t.place', 'ASC'),
            default => $qb->orderBy('t.urgent', 'DESC')->addOrderBy('t.recuLe', 'DESC'),
        };

        $trouves = $qb->addOrderBy('t.id', 'DESC')->setFirstResult(($page - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE)->getQuery()->getResult();
        // Charge les équipes en une fois. Une jointure plus haut fausserait le nombre de tickets par page
        $this->createQueryBuilder('t')->leftJoin('t.affectations', 'a')->leftJoin('a.intervenant', 'i')->addSelect('a', 'i')
            ->andWhere('t IN (:trouves)')->setParameter('trouves', $trouves)->getQuery()->getResult();

        return [
            'tickets' => $trouves,
            'total' => $total,
        ];
    }

    /** @return array<string, int> Nombre de tickets par statut, plus « ouverts ». */
    /**
     * Temps passé par bateau, d'après la durée réelle saisie à la fin de chaque intervention.
     *
     * @return list<array{bateau: string, minutes: int, interventions: int, derniere: ?string}>
     */
    public function heuresParBateau(?int $annee = null): array
    {
        $qb = $this->visibles()
            ->select('t.bateauNom AS bateau, SUM(t.dureeReelle) AS minutes, COUNT(t.id) AS interventions, MAX(t.termineLe) AS derniere')
            ->andWhere('t.dureeReelle IS NOT NULL')
            ->groupBy('t.bateauNom')
            ->orderBy('minutes', 'DESC');

        if (null !== $annee) {
            $qb->andWhere('t.termineLe >= :debut AND t.termineLe < :fin')
                ->setParameter('debut', new \DateTimeImmutable("$annee-01-01"))
                ->setParameter('fin', new \DateTimeImmutable(($annee + 1).'-01-01'));
        }

        return array_map(static fn (array $l) => [
            'bateau' => (string) $l['bateau'],
            'minutes' => (int) $l['minutes'],
            'interventions' => (int) $l['interventions'],
            'derniere' => $l['derniere'],
        ], $qb->getQuery()->getArrayResult());
    }

    /** @return list<int> Années où des interventions ont été terminées, de la plus récente à la plus ancienne */
    public function anneesTerminees(): array
    {
        $lignes = $this->visibles()
            ->select('t.termineLe')
            ->andWhere('t.termineLe IS NOT NULL')
            ->getQuery()
            ->getArrayResult();

        $annees = array_unique(array_map(static fn (array $l) => (int) $l['termineLe']->format('Y'), $lignes));
        rsort($annees);

        return array_values($annees);
    }

    public function compterParStatut(): array
    {
        $lignes = $this->visibles()->select('t.statut, COUNT(t.id) AS nombre')->groupBy('t.statut')->getQuery()->getArrayResult();
        $nombres = array_fill_keys(array_keys(Ticket::STATUTS), 0);

        foreach ($lignes as $ligne) {
            $nombres[$ligne['statut']] = (int) $ligne['nombre'];
        }

        return ['ouverts' => array_sum($nombres) - $nombres[Ticket::STATUT_TERMINE], 'spam' => $this->count(['spam' => true])] + $nombres;
    }

    /**
     * @param list<string> $statuts
     *
     * @return list<Ticket>
     */
    public function parStatuts(array $statuts, int $limite = 100): array
    {
        return $this->visibles()
            ->andWhere('t.statut IN (:statuts)')->setParameter('statuts', $statuts)
            ->orderBy('t.urgent', 'DESC')->addOrderBy('t.recuLe', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()->getResult();
    }

    /**
     * Tickets qui réservent vraiment du temps : ni terminés, ni en stand-by.
     *
     * @return list<Ticket>
     */
    public function occupantLePlanning(\DateTimeImmutable $du, \DateTimeImmutable $au, Intervenant $intervenant): array
    {
        return $this->entre($du, $au)
            ->andWhere('t.statut IN (:statuts)')->setParameter('statuts', [Ticket::STATUT_PLANIFIE, Ticket::STATUT_EN_COURS])
            ->innerJoin('t.affectations', 'a', 'WITH', 'a.intervenant = :intervenant AND a.finiLe IS NULL')->setParameter('intervenant', $intervenant)
            ->getQuery()->getResult();
    }

    /** @return list<Ticket> */
    public function auPlanning(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        return $this->entre($du, $au)
            ->innerJoin('t.affectations', 'a')->innerJoin('a.intervenant', 'i')->addSelect('a', 'i')
            ->getQuery()->getResult();
    }

    /**
     * Tâches à montrer sur la tablette : tout ce qui n'est pas fini, et ce qui a été fini depuis la date donnée.
     *
     * @return list<Ticket>
     */
    public function pourAtelier(Intervenant $intervenant, \DateTimeImmutable $finisDepuis): array
    {
        return $this->visibles()
            ->innerJoin('t.affectations', 'a', 'WITH', 'a.intervenant = :intervenant')->setParameter('intervenant', $intervenant)
            ->andWhere('t.statut IN (:ouverts) OR (t.statut = :termine AND t.termineLe >= :depuis)')
            ->setParameter('ouverts', [Ticket::STATUT_PLANIFIE, Ticket::STATUT_EN_COURS, Ticket::STATUT_STANDBY])
            ->setParameter('termine', Ticket::STATUT_TERMINE)
            ->setParameter('depuis', $finisDepuis)
            ->orderBy('t.debutPrevu', 'ASC')
            ->getQuery()->getResult();
    }

    public function nombreOuvertsPour(Intervenant $intervenant): int
    {
        return (int) $this->visibles()->select('COUNT(t.id)')
            ->innerJoin('t.affectations', 'a', 'WITH', 'a.intervenant = :intervenant AND a.finiLe IS NULL')->setParameter('intervenant', $intervenant)
            ->andWhere('t.statut IN (:ouverts)')->setParameter('ouverts', [Ticket::STATUT_PLANIFIE, Ticket::STATUT_EN_COURS, Ticket::STATUT_STANDBY])
            ->getQuery()->getSingleScalarResult();
    }

    /** @return list<Ticket> Du plus récent au plus ancien */
    public function pourNavire(Navire $navire): array
    {
        return $this->visibles()->andWhere('t.navire = :navire')->setParameter('navire', $navire)
            ->orderBy('t.recuLe', 'DESC')->addOrderBy('t.id', 'DESC')->getQuery()->getResult();
    }

    /** @return list<Ticket> Tickets jamais rapprochés d'une fiche, du plus ancien au plus récent */
    public function sansNavire(): array
    {
        return $this->jamaisRapproches()->orderBy('t.recuLe', 'ASC')->addOrderBy('t.id', 'ASC')->getQuery()->getResult();
    }

    public function nombreSansNavire(): int
    {
        return (int) $this->jamaisRapproches()->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    private function jamaisRapproches(): QueryBuilder
    {
        return $this->visibles()->andWhere('t.navire IS NULL AND t.navireAChoisir = false');
    }

    /** @return list<Ticket> Tickets terminés dont l'intervention n'est ni validée ni écartée */
    public function interventionsAValider(): array
    {
        return $this->aValider()->orderBy('t.termineLe', 'DESC')->getQuery()->getResult();
    }

    public function nombreInterventionsAValider(): int
    {
        return (int) $this->aValider()->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    private function aValider(): QueryBuilder
    {
        return $this->visibles()
            ->andWhere('t.statut = :termine')->setParameter('termine', Ticket::STATUT_TERMINE)
            ->andWhere('t.navire IS NOT NULL AND t.sansIntervention = false')
            ->andWhere(\sprintf('NOT EXISTS (SELECT i.id FROM %s i WHERE i.ticket = t)', Intervention::class));
    }

    /** Un spam ne doit apparaître ni au planning, ni à l'atelier, ni dans les heures. */
    private function visibles(): QueryBuilder
    {
        return $this->createQueryBuilder('t')->andWhere('t.spam = false');
    }

    private function entre(\DateTimeImmutable $du, \DateTimeImmutable $au): QueryBuilder
    {
        return $this->visibles()
            ->andWhere('t.debutPrevu >= :du AND t.debutPrevu < :au')
            ->setParameter('du', $du)->setParameter('au', $au)
            ->orderBy('t.debutPrevu', 'ASC');
    }
}
