<?php

namespace App\Repository;

use App\Entity\Bateau;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Bateau>
 */
class BateauRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bateau::class);
    }

    /**
     * Annonces visibles sur le site, les bateaux vendus en dernier.
     *
     * @return list<Bateau>
     */
    public function annonces(string $type = '', int $prixMin = 0, ?int $prixMax = null, bool $avecVendus = false): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.photos', 'p')->addSelect('p')
            ->andWhere('b.publie = true')
            ->andWhere('b.prix >= :min')->setParameter('min', $prixMin)
            ->orderBy('b.vendu', 'ASC')->addOrderBy('b.creeLe', 'DESC')->addOrderBy('p.position', 'ASC');

        if ('' !== $type) {
            $qb->andWhere('b.type = :type')->setParameter('type', $type);
        }

        if (null !== $prixMax) {
            $qb->andWhere('b.prix < :max')->setParameter('max', $prixMax);
        }

        if (!$avecVendus) {
            $qb->andWhere('b.vendu = false');
        }

        return $qb->getQuery()->getResult();
    }

    /** @return list<Bateau> */
    public function pourAdmin(): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.photos', 'p')->addSelect('p')
            ->orderBy('b.vendu', 'ASC')->addOrderBy('b.creeLe', 'DESC')->addOrderBy('p.position', 'ASC')
            ->getQuery()->getResult();
    }
}
