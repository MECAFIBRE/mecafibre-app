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
}
