<?php

namespace App\Service;

use App\Entity\Manutention;
use App\Repository\ManutentionRepository;

/** Place les mises à terre et à flot dans le planning. */
class Manutentions
{
    public function __construct(private readonly ManutentionRepository $manutentions)
    {
    }

    /**
     * Mouvements et bateaux à terre, du premier jour compris au dernier non compris.
     * Un bateau n'est pas compté à terre les jours où il est levé ou remis à l'eau : le mouvement le montre déjà.
     *
     * @return array<string, array{mouvements: list<Mouvement>, a_terre: list<Manutention>}> Par jour (Y-m-d)
     */
    public function calendrier(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $debut = $debut->setTime(0, 0);
        $manutentions = $this->manutentions->entre($debut, $fin);
        $jours = [];

        for ($jour = $debut; $jour < $fin; $jour = $jour->modify('+1 day')) {
            $date = $jour->format('Y-m-d');
            $mouvements = $aTerre = [];

            foreach ($manutentions as $manutention) {
                foreach (array_keys(Manutention::MOUVEMENTS) as $type) {
                    if ($manutention->getDate($type)?->format('Y-m-d') === $date) {
                        $mouvements[] = new Mouvement($manutention, $type, $manutention->getDate($type));
                    }
                }

                $terre = $manutention->getMiseATerre()?->format('Y-m-d');
                $flot = $manutention->getMiseAFlot()?->format('Y-m-d');

                if (null !== $terre && $terre < $date && (null === $flot || $flot > $date)) {
                    $aTerre[] = $manutention;
                }
            }

            usort($mouvements, static fn (Mouvement $a, Mouvement $b) => $a->le <=> $b->le);
            $jours[$date] = ['mouvements' => $mouvements, 'a_terre' => $aTerre];
        }

        return $jours;
    }

    /**
     * @param array<string, array{mouvements: list<Mouvement>, a_terre: list<Manutention>}> $calendrier
     *
     * @return list<Mouvement> Le planning n'affiche que du lundi au vendredi : ceux-ci se montrent à part
     */
    public function duWeekEnd(array $calendrier): array
    {
        $mouvements = [];

        foreach ($calendrier as $jour) {
            array_push($mouvements, ...array_filter($jour['mouvements'], static fn (Mouvement $m) => (int) $m->le->format('N') > 5));
        }

        return $mouvements;
    }
}
