<?php

namespace App\Repository;

use App\Entity\Piece;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Piece>
 */
class PieceRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 48;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Piece::class);
    }

    /** @return array{pieces: list<Piece>, total: int} Pièces visibles sur le site, les disponibles d'abord. */
    public function catalogue(string $recherche = '', string $categorie = '', string $etat = '', int $page = 1): array
    {
        $qb = $this->createQueryBuilder('p')->andWhere('p.publie = true');
        $this->filtrer($qb, $recherche);

        if ('' !== $categorie) {
            $qb->andWhere('p.categorie = :categorie')->setParameter('categorie', $categorie);
        }

        if ('' !== $etat) {
            $qb->andWhere('p.etat = :etat')->setParameter('etat', $etat);
        }

        return $this->paginer($qb, $page);
    }

    /** @return array{pieces: list<Piece>, total: int} */
    public function pourAdmin(string $recherche = '', int $page = 1): array
    {
        $qb = $this->createQueryBuilder('p');
        $this->filtrer($qb, $recherche);

        return $this->paginer($qb, $page);
    }

    /** @return list<Piece> Toutes les pièces visibles sur le site. */
    public function publiees(): array
    {
        return $this->findBy(['publie' => true], ['id' => 'ASC']);
    }

    /** @return list<Piece> Autres pièces de la même catégorie, en stock d'abord. */
    public function voisines(Piece $piece, int $limite = 4): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.publie = true AND p.categorie = :categorie AND p.id != :id')
            ->setParameter('categorie', $piece->getCategorie())->setParameter('id', $piece->getId())
            ->orderBy('p.disponible', 'DESC')->addOrderBy('p.creeLe', 'DESC')->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()->getResult();
    }

    private function filtrer(QueryBuilder $qb, string $recherche): void
    {
        foreach (preg_split('/\s+/', mb_strtolower($recherche), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $i => $mot) {
            $qb->andWhere("LOWER(p.nom) LIKE :mot$i OR LOWER(p.reference) LIKE :mot$i OR LOWER(p.description) LIKE :mot$i")
                ->setParameter("mot$i", '%'.str_replace(['%', '_'], '', $mot).'%');
        }
    }

    /** @return array{pieces: list<Piece>, total: int} */
    private function paginer(QueryBuilder $qb, int $page): array
    {
        return [
            'total' => (int) (clone $qb)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult(),
            'pieces' => $qb->orderBy('p.disponible', 'DESC')->addOrderBy('p.nom', 'ASC')->addOrderBy('p.id', 'ASC')
                ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE)
                ->getQuery()->getResult(),
        ];
    }
}
