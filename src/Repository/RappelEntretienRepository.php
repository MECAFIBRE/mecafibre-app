<?php

namespace App\Repository;

use App\Entity\Intervention;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\RappelEntretien;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<RappelEntretien>
 */
class RappelEntretienRepository extends ServiceEntityRepository
{
    /** Un rappel par date s'affiche un mois avant. */
    private const AVANCE = '+30 days';

    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, RappelEntretien::class);
    }

    /** @return list<RappelEntretien> */
    public function aFaire(Navire $navire): array
    {
        return $this->findBy(['navire' => $navire, 'faitLe' => null], ['echeance' => 'ASC', 'heures' => 'ASC']);
    }

    /** @return list<RappelEntretien> Date proche ou passée, ou heures moteur atteintes */
    public function dus(): array
    {
        return $this->createQueryBuilder('r')->join('r.navire', 'n')->addSelect('n')
            ->andWhere('r.faitLe IS NULL')
            ->andWhere(\sprintf(
                'r.echeance <= :bientot
                OR r.heures <= (SELECT MAX(m.heures) FROM %s m WHERE m.navire = n)
                OR r.heures <= (SELECT MAX(i.heuresMoteur) FROM %s i WHERE i.navire = n)',
                MoteurNavire::class,
                Intervention::class,
            ))
            ->setParameter('bientot', $this->clock->now()->modify(self::AVANCE)->setTime(0, 0))
            ->orderBy('r.echeance', 'ASC')->addOrderBy('r.id', 'ASC')
            ->getQuery()->getResult();
    }
}
