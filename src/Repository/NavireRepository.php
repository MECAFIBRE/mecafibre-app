<?php

namespace App\Repository;

use App\Entity\Navire;
use App\Entity\ProprieteNavire;
use App\Service\Normalisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Navire>
 */
class NavireRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Navire::class);
    }

    /**
     * Cherche le texte entier (« ST C30893 », « 06 39 98 »), ou chacun de ses mots (« Jecrhys Dupont »).
     *
     * @return array{navires: list<Navire>, total: int}
     */
    public function rechercher(string $recherche, string $situation, int $page): array
    {
        $qb = $this->createQueryBuilder('n');

        if (isset(Navire::SITUATIONS[$situation])) {
            $qb->andWhere('n.situation = :situation')->setParameter('situation', $situation);
        }

        if ('' !== trim($recherche)) {
            $mots = array_values(array_filter(array_map(Normalisation::texte(...), preg_split('/\s+/', $recherche) ?: [])));
            $entier = Normalisation::texte($recherche);

            if ('' === $entier) {
                return ['navires' => [], 'total' => 0];
            }

            $trouve = static fn (string $cle) => \sprintf(
                '(n.nomCompare LIKE :%1$s OR n.immatriculationComparee LIKE :%1$s OR EXISTS (SELECT r%1$s.id FROM %2$s r%1$s JOIN r%1$s.proprietaire p%1$s WHERE r%1$s.navire = n AND r%1$s.jusqua IS NULL AND (p%1$s.nomCompare LIKE :%1$s OR p%1$s.telephoneCompare LIKE :%1$s)))',
                $cle,
                ProprieteNavire::class,
            );
            $conditions = [];

            foreach ($mots as $i => $mot) {
                $conditions[] = $trouve("mot$i");
                $qb->setParameter("mot$i", "%$mot%");
            }

            $telephone = Normalisation::telephone($recherche);
            $qb->andWhere($trouve('entier').' OR ('.implode(' AND ', $conditions).')')
                // Un numéro saisi avec l'indicatif +33 retrouve celui enregistré avec un zéro
                ->setParameter('entier', '%'.(preg_match('/^[\d\s+().\/-]+$/', $recherche) && '' !== $telephone ? $telephone : $entier).'%');
        }

        return [
            'total' => (int) (clone $qb)->select('COUNT(n.id)')->getQuery()->getSingleScalarResult(),
            'navires' => $qb->orderBy('n.nomCompare', 'ASC')->addOrderBy('n.id', 'ASC')
                ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE)
                ->getQuery()->getResult(),
        ];
    }

    /** @return list<Navire> Navires de même immatriculation, ou dont le nom est identique ou proche */
    public function ressemblants(string $nom, string $immatriculation, ?int $sauf = null): array
    {
        $nom = Normalisation::texte($nom);
        $immatriculation = Normalisation::texte($immatriculation);
        $ids = [];

        foreach ($this->createQueryBuilder('n')->select('n.id, n.nomCompare, n.immatriculationComparee')->getQuery()->getArrayResult() as $autre) {
            if ($autre['id'] === $sauf) {
                continue;
            }

            if (('' !== $immatriculation && $immatriculation === $autre['immatriculationComparee']) || $this->nomsProches($nom, $autre['nomCompare'])) {
                $ids[] = $autre['id'];
            }
        }

        return [] === $ids ? [] : $this->findBy(['id' => $ids], ['nomCompare' => 'ASC'], 10);
    }

    /** Une faute de frappe est tolérée à partir de cinq lettres, deux à partir de neuf. */
    private function nomsProches(string $a, string $b): bool
    {
        if ('' === $a || '' === $b) {
            return false;
        }

        $longueur = min(\strlen($a), \strlen($b));

        return $a === $b || ($longueur >= 5 && levenshtein($a, $b) <= ($longueur >= 9 ? 2 : 1));
    }
}
