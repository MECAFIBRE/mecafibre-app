<?php

namespace App\Service;

use App\Entity\DeclarationChantier;
use App\Entity\Pointage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Heures de chantier déclarées sur la tablette. Elles ne deviennent des pointages
 * qu'une fois acceptées par un responsable, et portent alors son nom.
 */
class DeclarationsChantier
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Pointages $pointages,
    ) {
    }

    public function deposer(DeclarationChantier $declaration): void
    {
        $this->em->persist($declaration);
        $this->em->flush();
    }

    /** Transforme la déclaration en pointages réels : arrivée, pause éventuelle, départ. */
    public function accepter(DeclarationChantier $declaration, string $responsable): void
    {
        if (!$declaration->enAttente()) {
            return;
        }

        $intervenant = $declaration->getIntervenant();
        $prefixe = 'chantier-'.$declaration->getId();
        $debut = $declaration->debutComplet();
        $fin = $declaration->finComplete();
        $auteur = \sprintf('%s, validé par %s', $intervenant->getPrenom(), $responsable);

        $this->pointages->enregistrer($intervenant, Pointage::ARRIVEE, $auteur, $prefixe.'-a', $debut, Pointage::SOURCE_CHANTIER);

        // Le salarié donne une durée de pause, pas des horaires : elle est posée au milieu de
        // la journée. Le temps travaillé est juste, l'heure exacte de la pause est approchée.
        if ($pause = $declaration->getMinutesPause()) {
            $milieu = $debut->modify('+'.intdiv(($fin->getTimestamp() - $debut->getTimestamp()) / 60, 2).' minutes');
            $this->pointages->enregistrer($intervenant, Pointage::PAUSE_DEBUT, $auteur, $prefixe.'-pd', $milieu->modify('-'.intdiv($pause, 2).' minutes'), Pointage::SOURCE_CHANTIER);
            $this->pointages->enregistrer($intervenant, Pointage::PAUSE_FIN, $auteur, $prefixe.'-pf', $milieu->modify('+'.($pause - intdiv($pause, 2)).' minutes'), Pointage::SOURCE_CHANTIER);
        }

        $this->pointages->enregistrer($intervenant, Pointage::DEPART, $auteur, $prefixe.'-d', $fin, Pointage::SOURCE_CHANTIER);

        $declaration->setStatut(DeclarationChantier::ACCEPTEE)
            ->setDecideePar($responsable)
            ->setDecideeLe(new \DateTimeImmutable());

        $this->em->flush();
    }

    public function refuser(DeclarationChantier $declaration, string $responsable, string $raison): void
    {
        if (!$declaration->enAttente()) {
            return;
        }

        $declaration->setStatut(DeclarationChantier::REFUSEE)
            ->setReponse($raison)
            ->setDecideePar($responsable)
            ->setDecideeLe(new \DateTimeImmutable());

        $this->em->flush();
    }
}
