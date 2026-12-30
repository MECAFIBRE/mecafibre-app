<?php

namespace App\Repository;

use App\Entity\Intervenant;
use App\Entity\ValidationSemaine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ValidationSemaine>
 */
class ValidationSemaineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ValidationSemaine::class);
    }

    public function pour(Intervenant $intervenant, \DateTimeImmutable $lundi): ?ValidationSemaine
    {
        return $this->findOneBy(['intervenant' => $intervenant, 'lundi' => $lundi->setTime(0, 0)]);
    }

    /** Minutes de repos compensateur acquises par un salarié, toutes semaines validées confondues. */
    public function minutesReposAcquises(Intervenant $intervenant): int
    {
        return (int) $this->createQueryBuilder('v')
            ->select('COALESCE(SUM(v.minutesRepos), 0)')
            ->andWhere('v.intervenant = :qui')
            ->andWhere('v.adminLe IS NOT NULL')
            ->setParameter('qui', $intervenant)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
