<?php

namespace App\Repository;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Pointage>
 */
class PointageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Pointage::class);
    }

    /**
     * Pointages retenus pour un intervalle : les lignes corrigées sont écartées au profit de leur correction.
     *
     * @return list<Pointage>
     */
    public function retenus(Intervenant $intervenant, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $lignes = $this->createQueryBuilder('p')
            ->andWhere('p.intervenant = :qui')
            ->andWhere('p.moment >= :debut AND p.moment < :fin')
            ->setParameter('qui', $intervenant)
            ->setParameter('debut', $debut)
            ->setParameter('fin', $fin)
            ->orderBy('p.moment', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();

        $remplaces = [];

        foreach ($lignes as $ligne) {
            if ($ancienne = $ligne->getCorrige()) {
                $remplaces[$ancienne->getId()] = true;
            }
        }

        return array_values(array_filter($lignes, static fn (Pointage $p) => !isset($remplaces[$p->getId()])));
    }

    public function existeDeja(string $cleUnicite): bool
    {
        return null !== $this->findOneBy(['cleUnicite' => $cleUnicite]);
    }

    /** Dernier pointage retenu, pour savoir quels boutons proposer. */
    public function dernier(Intervenant $intervenant): ?Pointage
    {
        $jour = new \DateTimeImmutable('today');
        $lignes = $this->retenus($intervenant, $jour, $jour->modify('+1 day'));

        return $lignes ? end($lignes) : null;
    }
}
