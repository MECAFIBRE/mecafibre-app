<?php

namespace App\Repository;

use App\Entity\Manutention;
use App\Entity\Navire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Manutention>
 */
class ManutentionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Manutention::class);
    }

    /** @return list<Manutention> Bateaux à terre en ce moment, ceux sans mise à flot prévue en dernier */
    public function aTerre(\DateTimeImmutable $maintenant): array
    {
        $manutentions = $this->avecNavire()->andWhere('m.miseATerre <= :maintenant AND (m.miseAFlot IS NULL OR m.miseAFlot > :maintenant)')
            ->setParameter('maintenant', $maintenant)->orderBy('m.miseATerre', 'ASC')->getQuery()->getResult();
        usort($manutentions, static fn (Manutention $a, Manutention $b) => [null === $a->getMiseAFlot(), $a->getMiseAFlot()] <=> [null === $b->getMiseAFlot(), $b->getMiseAFlot()]);

        return $manutentions;
    }

    /** @return list<Manutention> */
    public function aVenir(\DateTimeImmutable $maintenant): array
    {
        return $this->avecNavire()->addSelect('COALESCE(m.miseATerre, m.miseAFlot) AS HIDDEN debut')
            ->andWhere('m.miseATerre > :maintenant OR (m.miseATerre IS NULL AND m.miseAFlot > :maintenant)')
            ->setParameter('maintenant', $maintenant)->orderBy('debut', 'ASC')->getQuery()->getResult();
    }

    /** @return list<Manutention> Les dernières terminées, la plus récente d'abord */
    public function terminees(\DateTimeImmutable $maintenant, int $nombre = 30): array
    {
        return $this->avecNavire()->andWhere('m.miseAFlot <= :maintenant')->setParameter('maintenant', $maintenant)
            ->orderBy('m.miseAFlot', 'DESC')->setMaxResults($nombre)->getQuery()->getResult();
    }

    /** @return list<Manutention> Celles qui ont un mouvement, ou un bateau à terre, entre ces deux dates. La seconde est exclue. */
    public function entre(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        return $this->avecNavire()
            ->andWhere('(m.miseATerre < :fin AND (m.miseAFlot IS NULL OR m.miseAFlot >= :debut)) OR (m.miseATerre IS NULL AND m.miseAFlot >= :debut AND m.miseAFlot < :fin)')
            ->setParameter('debut', $debut)->setParameter('fin', $fin)
            ->orderBy('m.id', 'ASC')->getQuery()->getResult();
    }

    /** @return list<Manutention> */
    public function duNavire(Navire $navire): array
    {
        return $this->createQueryBuilder('m')->addSelect('COALESCE(m.miseATerre, m.miseAFlot) AS HIDDEN debut')
            ->andWhere('m.navire = :navire')->setParameter('navire', $navire)->orderBy('debut', 'DESC')->getQuery()->getResult();
    }

    private function avecNavire(): QueryBuilder
    {
        return $this->createQueryBuilder('m')->leftJoin('m.navire', 'n')->addSelect('n');
    }
}
