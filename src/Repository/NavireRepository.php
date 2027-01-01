<?php

namespace App\Repository;

use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\ProprieteNavire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use App\Service\Normalisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<Navire>
 */
class NavireRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 50;

    public const FILTRES = [
        'tickets' => 'Tickets ouverts',
        'travaux' => 'En travaux',
        'prevoir' => 'Travaux à prévoir',
        'rappels' => 'Entretien à faire',
        'sans_proprietaire' => 'Sans propriétaire',
        'ancien' => "Rien depuis plus d'un an",
    ];

    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock, private readonly RappelEntretienRepository $rappels)
    {
        parent::__construct($registry, Navire::class);
    }

    /**
     * Cherche le texte entier (« ST C30893 », « 06 39 98 »), ou chacun de ses mots (« Jecrhys Dupont »).
     *
     * @param int|null $parPage Null pour tout avoir, sans pages
     *
     * @return array{navires: list<Navire>, total: int}
     */
    public function rechercher(string $recherche, string $situation, string $filtre, int $page, ?int $parPage = self::PAR_PAGE): array
    {
        $qb = $this->createQueryBuilder('n');

        if (isset(Navire::SITUATIONS[$situation])) {
            $qb->andWhere('n.situation = :situation')->setParameter('situation', $situation);
        }

        $this->filtrer($qb, $filtre);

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
                ->setFirstResult((max(1, $page) - 1) * (int) $parPage)->setMaxResults($parPage)
                ->getQuery()->getResult(),
        ];
    }

    private function filtrer(QueryBuilder $qb, string $filtre): void
    {
        // Deux sous-requêtes d'une même recherche ont besoin d'alias différents
        $existe = static fn (string $classe, string $condition, string $alias = 'x') => \sprintf('EXISTS (SELECT %2$s.id FROM %1$s %2$s WHERE %2$s.navire = n AND %3$s)', $classe, $alias, $condition);

        match ($filtre) {
            'tickets' => $qb->andWhere($existe(Ticket::class, 'x.spam = false AND x.statut != :termine'))->setParameter('termine', Ticket::STATUT_TERMINE),
            'travaux' => $qb->andWhere("n.situation = 'en_travaux' OR ".$existe(Ticket::class, 'x.spam = false AND x.statut = :en_cours'))->setParameter('en_cours', Ticket::STATUT_EN_COURS),
            'prevoir' => $qb->andWhere($existe(Intervention::class, 'x.aPrevoir IS NOT NULL AND x.prevuFait = false')),
            // Un bateau parti n'a plus à être relancé
            'ancien' => $qb->andWhere("n.situation IS NULL OR n.situation != 'parti'")
                ->andWhere('NOT '.$existe(Intervention::class, 'x.jour >= :unAn'))
                ->andWhere('NOT '.$existe(Ticket::class, 'y.termineLe >= :unAn', 'y'))
                ->setParameter('unAn', $this->clock->now()->modify('-1 year')->setTime(0, 0)),
            'sans_proprietaire' => $qb->andWhere('NOT '.$existe(ProprieteNavire::class, 'x.jusqua IS NULL')),
            'rappels' => $qb->andWhere('n IN (:avecRappel)')->setParameter('avecRappel', array_map(static fn (RappelEntretien $r) => $r->getNavire()->getId(), $this->rappels->dus()) ?: [0]),
            default => null,
        };
    }

    /** @return list<Navire> Navires que ce propriétaire possède aujourd'hui */
    public function de(Proprietaire $proprietaire): array
    {
        return $this->createQueryBuilder('n')
            ->andWhere(\sprintf('EXISTS (SELECT r.id FROM %s r WHERE r.navire = n AND r.proprietaire = :proprietaire AND r.jusqua IS NULL)', ProprieteNavire::class))
            ->setParameter('proprietaire', $proprietaire)->orderBy('n.nomCompare', 'ASC')->getQuery()->getResult();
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

            if (('' !== $immatriculation && $immatriculation === $autre['immatriculationComparee']) || Normalisation::nomsProches($nom, $autre['nomCompare'])) {
                $ids[] = $autre['id'];
            }
        }

        return [] === $ids ? [] : $this->findBy(['id' => $ids], ['nomCompare' => 'ASC'], 10);
    }
}
