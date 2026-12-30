<?php

namespace App\Repository;

use App\Entity\Intervention;
use App\Entity\Navire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Intervention>
 */
class InterventionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Intervention::class);
    }

    /** @return list<Intervention> */
    public function pourNavire(Navire $navire): array
    {
        return $this->findBy(['navire' => $navire], ['jour' => 'DESC', 'id' => 'DESC']);
    }

    /** @return list<Intervention> Travaux à prévoir qui ne sont pas encore faits */
    public function aPrevoir(Navire $navire): array
    {
        return array_values(array_filter($this->pourNavire($navire), static fn (Intervention $i) => !$i->isPrevuFait() && null !== $i->getAPrevoir()));
    }

    /** @return list<Intervention> Interventions saisies sans ticket : leur temps n'est compté nulle part ailleurs */
    public function sansTicket(?int $annee = null): array
    {
        $qb = $this->createQueryBuilder('i')->join('i.navire', 'n')->addSelect('n')
            ->andWhere('i.ticket IS NULL')->andWhere('i.minutes IS NOT NULL');

        if (null !== $annee) {
            $qb->andWhere('i.jour >= :debut AND i.jour < :fin')
                ->setParameter('debut', new \DateTimeImmutable("$annee-01-01"))
                ->setParameter('fin', new \DateTimeImmutable(($annee + 1).'-01-01'));
        }

        return $qb->getQuery()->getResult();
    }
}
