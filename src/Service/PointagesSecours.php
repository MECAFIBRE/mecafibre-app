<?php

namespace App\Service;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Entity\PointageSecours;
use App\Repository\PointageSecoursRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Pointages faits sans réseau : reçus en attente, puis acceptés ou refusés par un responsable. */
class PointagesSecours
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PointageSecoursRepository $secours,
        private readonly Pointages $pointages,
    ) {
    }

    public function recevoir(Intervenant $intervenant, string $type, \DateTimeImmutable $moment, string $cle): void
    {
        // La tablette renvoie tant qu'elle n'a pas de confirmation : la clé empêche le doublon
        if (null !== $this->secours->findOneBy(['cleUnicite' => $cle])) {
            return;
        }

        $this->em->persist(new PointageSecours($intervenant, $type, $moment, $cle));
        $this->em->flush();
    }

    public function accepter(PointageSecours $secours, string $responsable): void
    {
        if (!$secours->enAttente()) {
            return;
        }

        $secours->decider(PointageSecours::ACCEPTE, $responsable);
        $this->pointages->enregistrer(
            $secours->getIntervenant(),
            $secours->getType(),
            mb_substr(\sprintf('%s, validé par %s', $secours->getIntervenant()->getPrenom(), $responsable), 0, 120),
            $secours->getCleUnicite(),
            $secours->getMoment(),
            Pointage::SOURCE_SECOURS,
        );
        $this->em->flush();
    }

    public function refuser(PointageSecours $secours, string $responsable, string $motif): void
    {
        if ($secours->enAttente()) {
            $secours->decider(PointageSecours::REFUSE, $responsable, $motif);
            $this->em->flush();
        }
    }
}
