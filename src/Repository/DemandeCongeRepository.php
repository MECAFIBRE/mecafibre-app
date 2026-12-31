<?php

namespace App\Repository;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeConge>
 */
class DemandeCongeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeConge::class);
    }

    /** @return list<DemandeConge> */
    public function enAttente(): array
    {
        return $this->findBy(['statut' => DemandeConge::EN_ATTENTE], ['debut' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<DemandeConge> Demandes en attente ou acceptées d'un salarié */
    public function enCoursPour(Intervenant $intervenant): array
    {
        return $this->findBy(['intervenant' => $intervenant, 'statut' => [DemandeConge::EN_ATTENTE, DemandeConge::ACCEPTEE]], ['debut' => 'ASC']);
    }

    /** @return list<DemandeConge> Les dernières demandes d'un salarié, la plus récente d'abord */
    public function dernieresPour(Intervenant $intervenant, int $nombre = 12): array
    {
        return $this->findBy(['intervenant' => $intervenant], ['debut' => 'DESC', 'id' => 'DESC'], $nombre);
    }

    public function marquerVues(Intervenant $intervenant): void
    {
        $this->createQueryBuilder('d')->update()->set('d.reponseVue', 'true')
            ->andWhere('d.intervenant = :intervenant AND d.reponseVue = false')->setParameter('intervenant', $intervenant)
            ->getQuery()->execute();
    }

    /**
     * @param list<string> $statuts
     *
     * @return list<DemandeConge> Absences des membres actifs de l'équipe qui touchent ces jours, bornes comprises
     */
    public function entre(\DateTimeImmutable $debut, \DateTimeImmutable $fin, array $statuts = [DemandeConge::ACCEPTEE]): array
    {
        return $this->createQueryBuilder('d')
            ->join('d.intervenant', 'i')->addSelect('i')
            ->andWhere('i.actif = true AND d.statut IN (:statuts) AND d.debut <= :fin AND d.fin >= :debut')
            ->setParameter('statuts', $statuts)
            ->setParameter('debut', $debut, Types::DATE_IMMUTABLE)
            ->setParameter('fin', $fin, Types::DATE_IMMUTABLE)
            ->orderBy('d.debut', 'ASC')->addOrderBy('d.id', 'ASC')
            ->getQuery()->getResult();
    }
}
