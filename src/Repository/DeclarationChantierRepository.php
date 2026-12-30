<?php

namespace App\Repository;

use App\Entity\DeclarationChantier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DeclarationChantier>
 */
class DeclarationChantierRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeclarationChantier::class);
    }

    /** @return list<DeclarationChantier> */
    public function enAttente(): array
    {
        return $this->findBy(['statut' => DeclarationChantier::EN_ATTENTE], ['jour' => 'ASC', 'id' => 'ASC']);
    }

    public function nombreEnAttente(): int
    {
        return $this->count(['statut' => DeclarationChantier::EN_ATTENTE]);
    }

    /** @return list<DeclarationChantier> Chantiers acceptés, pour une année ou depuis le début */
    public function acceptees(?int $annee = null): array
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.statut = :statut')
            ->setParameter('statut', DeclarationChantier::ACCEPTEE)
            ->orderBy('d.jour', 'DESC');

        if (null !== $annee) {
            $qb->andWhere('d.jour >= :debut AND d.jour < :fin')
                ->setParameter('debut', new \DateTimeImmutable("$annee-01-01"))
                ->setParameter('fin', new \DateTimeImmutable(($annee + 1).'-01-01'));
        }

        return $qb->getQuery()->getResult();
    }
}
