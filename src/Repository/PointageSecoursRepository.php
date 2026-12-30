<?php

namespace App\Repository;

use App\Entity\Intervenant;
use App\Entity\PointageSecours;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PointageSecours>
 */
class PointageSecoursRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PointageSecours::class);
    }

    /** @return list<PointageSecours> */
    public function enAttente(): array
    {
        return $this->findBy(['statut' => PointageSecours::EN_ATTENTE], ['moment' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<PointageSecours> En attente pour un salarié, du plus ancien au plus récent */
    public function enAttentePour(Intervenant $intervenant, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.intervenant = :qui AND s.statut = :statut AND s.moment >= :debut AND s.moment < :fin')
            ->setParameter('qui', $intervenant)->setParameter('statut', PointageSecours::EN_ATTENTE)
            ->setParameter('debut', $debut)->setParameter('fin', $fin)
            ->orderBy('s.moment', 'ASC')->addOrderBy('s.id', 'ASC')
            ->getQuery()->getResult();
    }
}
