<?php

namespace App\Repository;

use App\Entity\Proprietaire;
use App\Service\Normalisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Proprietaire>
 */
class ProprietaireRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Proprietaire::class);
    }

    /** @return array{proprietaires: list<Proprietaire>, total: int} */
    public function rechercher(string $recherche, int $page): array
    {
        $qb = $this->createQueryBuilder('p');

        if ('' !== trim($recherche)) {
            $telephone = Normalisation::telephone($recherche);
            $qb->andWhere('p.nomCompare LIKE :texte OR LOWER(p.email) LIKE :email OR p.telephoneCompare LIKE :telephone')
                ->setParameter('texte', '%'.(Normalisation::texte($recherche) ?: '?').'%')
                ->setParameter('email', '%'.str_replace(['%', '_'], '', Normalisation::email($recherche)).'%')
                ->setParameter('telephone', '%'.(\strlen($telephone) >= 4 ? $telephone : '?').'%');
        }

        return [
            'total' => (int) (clone $qb)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult(),
            'proprietaires' => $qb->orderBy('p.nomCompare', 'ASC')->addOrderBy('p.id', 'ASC')
                ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE)
                ->getQuery()->getResult(),
        ];
    }

    /** @return list<Proprietaire> Fiches ayant le même téléphone ou le même email */
    public function memesCoordonnees(?string $telephone, ?string $email, ?Proprietaire $sauf = null): array
    {
        $telephone = Normalisation::telephone($telephone);
        $email = Normalisation::email($email);

        if ('' === $telephone && '' === $email) {
            return [];
        }

        // Une valeur vide ne doit pas rapprocher deux fiches sans téléphone
        $qb = $this->createQueryBuilder('p')
            ->andWhere("(p.telephoneCompare = :telephone AND p.telephoneCompare != '') OR (p.email = :email AND p.email != '')")
            ->setParameter('telephone', $telephone)->setParameter('email', $email)
            ->orderBy('p.nomCompare', 'ASC');

        if (null !== $sauf?->getId()) {
            $qb->andWhere('p.id != :sauf')->setParameter('sauf', $sauf->getId());
        }

        return $qb->getQuery()->getResult();
    }
}
