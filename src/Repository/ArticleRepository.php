<?php

namespace App\Repository;

use App\Entity\Article;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Article>
 */
class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    /** @return list<Article> Articles visibles sur le site, du plus récent au plus ancien. */
    public function publies(int $limite = 60, string $categorie = ''): array
    {
        $qb = $this->createQueryBuilder('a')
            ->andWhere('a.publie = true AND a.datePublication <= :aujourdhui')
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'), Types::DATE_IMMUTABLE)
            ->orderBy('a.datePublication', 'DESC')->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limite);

        if ('' !== $categorie) {
            $qb->andWhere('a.categorie = :categorie')->setParameter('categorie', $categorie);
        }

        return $qb->getQuery()->getResult();
    }
}
