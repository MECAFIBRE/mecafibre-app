<?php

namespace App\Repository;

use App\Entity\Demande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Demande>
 */
class DemandeRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Demande::class);
    }

    /** @return array{demandes: list<Demande>, total: int, nombres: array<string, int>} */
    public function pourAdmin(string $statut, int $page): array
    {
        $nombres = array_fill_keys(array_keys(Demande::STATUTS), 0);

        foreach ($this->createQueryBuilder('d')->select('d.statut, COUNT(d.id) AS nombre')->groupBy('d.statut')->getQuery()->getArrayResult() as $ligne) {
            $nombres[$ligne['statut']] = (int) $ligne['nombre'];
        }

        $nombres = ['ouvertes' => array_sum($nombres) - $nombres[Demande::STATUT_TRAITEE]] + $nombres;
        $qb = $this->createQueryBuilder('d')->orderBy('d.recueLe', 'DESC')->addOrderBy('d.id', 'DESC')
            ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE);

        if (isset(Demande::STATUTS[$statut])) {
            $qb->andWhere('d.statut = :statut')->setParameter('statut', $statut);
        } else {
            $statut = 'ouvertes';
            $qb->andWhere('d.statut != :traitee')->setParameter('traitee', Demande::STATUT_TRAITEE);
        }

        return ['demandes' => $qb->getQuery()->getResult(), 'total' => $nombres[$statut], 'nombres' => $nombres];
    }
}
