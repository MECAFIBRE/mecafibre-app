<?php

namespace App\Repository;

use App\Entity\Intervenant;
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
        $qb = $this->createQueryBuilder('t');

        if ('ouverts' === $statut) {
            $qb->andWhere('t.statut != :termine')->setParameter('termine', Ticket::STATUT_TERMINE);
        } else {
            $qb->andWhere('t.statut = :statut')->setParameter('statut', $statut);
        }

        foreach (preg_split('/\s+/', mb_strtolower($recherche), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $i => $mot) {
            $champs = ['bateauNom', 'place', 'nom', 'prenom', 'telephone', 'description'];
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

        $qb->leftJoin('t.intervenant', 'i')->addSelect('i')->addOrderBy('t.id', 'DESC');

        return [
            'tickets' => $qb->setFirstResult(($page - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE)->getQuery()->getResult(),
            'total' => $total,
        ];
    }

    /** @return array<string, int> Nombre de tickets par statut, plus « ouverts ». */
    public function compterParStatut(): array
    {
        $lignes = $this->createQueryBuilder('t')->select('t.statut, COUNT(t.id) AS nombre')->groupBy('t.statut')->getQuery()->getArrayResult();
        $nombres = array_fill_keys(array_keys(Ticket::STATUTS), 0);

        foreach ($lignes as $ligne) {
            $nombres[$ligne['statut']] = (int) $ligne['nombre'];
        }

        return ['ouverts' => array_sum($nombres) - $nombres[Ticket::STATUT_TERMINE]] + $nombres;
    }

    /**
     * @param list<string> $statuts
     *
     * @return list<Ticket>
     */
    public function parStatuts(array $statuts, int $limite = 100): array
    {
        return $this->createQueryBuilder('t')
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
            ->andWhere('t.intervenant = :intervenant')->setParameter('intervenant', $intervenant)
            ->getQuery()->getResult();
    }

    /** @return list<Ticket> */
    public function auPlanning(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        return $this->entre($du, $au)
            ->andWhere('t.intervenant IS NOT NULL')
            ->getQuery()->getResult();
    }

    /**
     * Tâches à montrer sur la tablette : tout ce qui n'est pas fini, et ce qui a été fini depuis la date donnée.
     *
     * @return list<Ticket>
     */
    public function pourAtelier(Intervenant $intervenant, \DateTimeImmutable $finisDepuis): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.intervenant = :intervenant')->setParameter('intervenant', $intervenant)
            ->andWhere('t.statut IN (:ouverts) OR (t.statut = :termine AND t.termineLe >= :depuis)')
            ->setParameter('ouverts', [Ticket::STATUT_PLANIFIE, Ticket::STATUT_EN_COURS, Ticket::STATUT_STANDBY])
            ->setParameter('termine', Ticket::STATUT_TERMINE)
            ->setParameter('depuis', $finisDepuis)
            ->orderBy('t.debutPrevu', 'ASC')
            ->getQuery()->getResult();
    }

    private function entre(\DateTimeImmutable $du, \DateTimeImmutable $au): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.debutPrevu >= :du AND t.debutPrevu < :au')
            ->setParameter('du', $du)->setParameter('au', $au)
            ->orderBy('t.debutPrevu', 'ASC');
    }
}
