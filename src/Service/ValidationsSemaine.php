<?php

namespace App\Service;

use App\Entity\Intervenant;
use App\Entity\ValidationSemaine;
use App\Repository\ValidationSemaineRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Validation des semaines et compteur de repos compensateur.
 *
 * Le repos n'est crédité qu'à la validation du responsable, jamais avant : une semaine
 * encore en cours ou contestée ne doit pas alimenter le compteur.
 */
class ValidationsSemaine
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidationSemaineRepository $validations,
        private readonly Pointages $pointages,
        private readonly float $tauxRepos,
    ) {
    }

    public function pour(Intervenant $intervenant, \DateTimeImmutable $lundi): ?ValidationSemaine
    {
        return $this->validations->pour($intervenant, $lundi);
    }

    /** Une semaine ne se valide qu'une fois terminée : on ne valide pas la semaine en cours. */
    public function validable(\DateTimeImmutable $lundi): bool
    {
        return $lundi->modify('+7 days') <= new \DateTimeImmutable('today');
    }

    public function validerParLeSalarie(Intervenant $intervenant, \DateTimeImmutable $lundi): ValidationSemaine
    {
        $validation = $this->trouverOuCreer($intervenant, $lundi);

        if (!$validation->valideeParLeSalarie()) {
            $validation->setSalarieLe(new \DateTimeImmutable());
            $this->em->flush();
        }

        return $validation;
    }

    /**
     * Fige les minutes de la semaine et crédite le repos compensateur dû au-delà du contrat.
     */
    public function validerParLAdmin(Intervenant $intervenant, \DateTimeImmutable $lundi, string $auteur): ValidationSemaine
    {
        $validation = $this->trouverOuCreer($intervenant, $lundi);

        if ($validation->valideeParLAdmin()) {
            return $validation;
        }

        $semaine = $this->pointages->semaine($intervenant, $lundi);
        $supplementaires = max(0, $semaine['ecart']);

        $validation
            ->setMinutesTravaillees($semaine['travaillees'])
            ->setMinutesRepos((int) round($supplementaires * $this->tauxRepos))
            ->setAdminLe(new \DateTimeImmutable())
            ->setAdminPar($auteur);

        $this->em->flush();

        return $validation;
    }

    public function minutesReposAcquises(Intervenant $intervenant, ?\DateTimeImmutable $avant = null): int
    {
        return $this->validations->minutesReposAcquises($intervenant, $avant);
    }

    public function taux(): float
    {
        return $this->tauxRepos;
    }

    private function trouverOuCreer(Intervenant $intervenant, \DateTimeImmutable $lundi): ValidationSemaine
    {
        $validation = $this->validations->pour($intervenant, $lundi);

        if (!$validation) {
            $validation = (new ValidationSemaine())->setIntervenant($intervenant)->setLundi($lundi->setTime(0, 0));
            $this->em->persist($validation);
            $this->em->flush();
        }

        return $validation;
    }
}
