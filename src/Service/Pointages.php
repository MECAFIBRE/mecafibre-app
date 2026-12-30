<?php

namespace App\Service;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Repository\PointageRepository;
use App\Repository\PointageSecoursRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Enregistrement des pointages et calcul des temps travaillés. */
class Pointages
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PointageRepository $pointages,
        private readonly PointageSecoursRepository $secours,
    ) {
    }

    /**
     * Actions proposées, selon le dernier pointage du jour. Aucune heure n'est préremplie :
     * le salarié ne peut qu'enchaîner les étapes dans un ordre possible.
     *
     * @return list<string>
     */
    public function actionsPossibles(Intervenant $intervenant): array
    {
        $dernier = $this->pointages->dernier($intervenant);
        $jour = new \DateTimeImmutable('today');
        $attente = $this->secours->enAttentePour($intervenant, $jour, $jour->modify('+1 day'));
        $secours = end($attente) ?: null;

        // Une arrivée pointée pendant une coupure doit permettre le départ, même avant sa validation
        if ($secours && (!$dernier || $secours->getMoment() > $dernier->getMoment())) {
            $dernier = $secours;
        }

        return match ($dernier?->getType()) {
            null => [Pointage::ARRIVEE],
            Pointage::ARRIVEE, Pointage::PAUSE_FIN => [Pointage::PAUSE_DEBUT, Pointage::DEPART],
            Pointage::PAUSE_DEBUT => [Pointage::PAUSE_FIN],
            default => [Pointage::ARRIVEE],
        };
    }

    /** Un pointage mis de côté hors connexion peut revenir plusieurs fois : la clé le reconnaît. */
    public function dejaRecu(string $cleUnicite): bool
    {
        return '' !== $cleUnicite && $this->pointages->existeDeja($cleUnicite);
    }

    /**
     * @return Pointage|null Le pointage créé, ou null si la clé a déjà été reçue
     */
    public function enregistrer(
        Intervenant $intervenant,
        string $type,
        string $saisiPar,
        string $cleUnicite,
        ?\DateTimeImmutable $moment = null,
        string $source = Pointage::SOURCE_TABLETTE,
    ): ?Pointage {
        // La tablette hors connexion rejoue ses pointages en attente : la clé empêche le doublon
        if ($this->pointages->existeDeja($cleUnicite)) {
            return null;
        }

        $pointage = (new Pointage())
            ->setIntervenant($intervenant)
            ->setType($type)
            ->setSaisiPar($saisiPar)
            ->setCleUnicite($cleUnicite)
            ->setSource($source);

        if ($moment) {
            $pointage->setMoment($moment);
        }

        $this->em->persist($pointage);
        $this->em->flush();

        return $pointage;
    }

    /**
     * Corrige un pointage sans effacer l'original : une nouvelle ligne le remplace et le désigne.
     */
    public function corriger(Pointage $original, \DateTimeImmutable $moment, string $auteur, string $motif): Pointage
    {
        $correction = (new Pointage())
            ->setIntervenant($original->getIntervenant())
            ->setType($original->getType())
            ->setMoment($moment)
            ->setSaisiPar($auteur)
            ->setMotif($motif)
            ->setCorrige($original)
            ->setSource(Pointage::SOURCE_ADMIN);

        $this->em->persist($correction);
        $this->em->flush();

        return $correction;
    }

    /**
     * Minutes travaillées sur un intervalle, pauses déduites. Une journée sans départ
     * n'est pas comptée au-delà du dernier pointage connu : rien n'est inventé.
     */
    public function minutesTravaillees(Intervenant $intervenant, \DateTimeImmutable $debut, \DateTimeImmutable $fin): int
    {
        $minutes = 0;
        $depuis = null;

        foreach ($this->pointages->retenus($intervenant, $debut, $fin) as $pointage) {
            $moment = $pointage->getMoment();
            $ouvre = \in_array($pointage->getType(), [Pointage::ARRIVEE, Pointage::PAUSE_FIN], true);

            if ($ouvre) {
                $depuis = $moment;

                continue;
            }

            $minutes += $this->minutesEntre($depuis, $moment);
            $depuis = null;
        }

        return $minutes;
    }

    private function minutesEntre(?\DateTimeImmutable $depuis, ?\DateTimeImmutable $jusqua): int
    {
        if (!$depuis || !$jusqua || $jusqua <= $depuis) {
            return 0;
        }

        return (int) round(($jusqua->getTimestamp() - $depuis->getTimestamp()) / 60);
    }

    /**
     * Détail d'une journée : heures d'entrée et de sortie, temps travaillé, temps de pause,
     * et si la journée est complète. Rien n'est deviné : une journée sans départ reste ouverte.
     *
     * @return array{arrivee: ?\DateTimeImmutable, depart: ?\DateTimeImmutable, minutes: int, pause: int, complete: bool, pointages: list<Pointage>}
     */
    public function journee(Intervenant $intervenant, \DateTimeImmutable $jour): array
    {
        $debut = $jour->setTime(0, 0);
        $lignes = $this->pointages->retenus($intervenant, $debut, $debut->modify('+1 day'));

        $arrivee = $depart = null;
        $minutes = $pause = 0;
        $ouvertDepuis = $pauseDepuis = null;

        foreach ($lignes as $ligne) {
            $moment = $ligne->getMoment();

            switch ($ligne->getType()) {
                case Pointage::ARRIVEE:
                    $arrivee ??= $moment;
                    $ouvertDepuis = $moment;
                    break;
                case Pointage::PAUSE_DEBUT:
                    $minutes += $this->minutesEntre($ouvertDepuis, $moment);
                    $ouvertDepuis = null;
                    $pauseDepuis = $moment;
                    break;
                case Pointage::PAUSE_FIN:
                    $pause += $this->minutesEntre($pauseDepuis, $moment);
                    $pauseDepuis = null;
                    $ouvertDepuis = $moment;
                    break;
                case Pointage::DEPART:
                    $minutes += $this->minutesEntre($ouvertDepuis, $moment);
                    $ouvertDepuis = null;
                    $depart = $moment;
                    break;
            }
        }

        return [
            'arrivee' => $arrivee,
            'depart' => $depart,
            'minutes' => $minutes,
            'pause' => $pause,
            'complete' => null !== $arrivee && null !== $depart,
            'pointages' => $lignes,
        ];
    }

    /** @return array{travaillees: int, contrat: int, ecart: int} Minutes de la semaine commençant au lundi donné */
    public function semaine(Intervenant $intervenant, \DateTimeImmutable $lundi): array
    {
        $travaillees = $this->minutesTravaillees($intervenant, $lundi, $lundi->modify('+7 days'));

        return [
            'travaillees' => $travaillees,
            'contrat' => $intervenant->getMinutesContrat(),
            'ecart' => $travaillees - $intervenant->getMinutesContrat(),
        ];
    }

}
