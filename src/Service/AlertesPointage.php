<?php

namespace App\Service;

use App\Entity\Intervenant;

/**
 * Contrôles sur les pointages d'une semaine. Les seuils reprennent les limites du code du travail ;
 * ils sont rassemblés ici pour être relus et ajustés à un accord d'entreprise sans toucher au reste.
 */
class AlertesPointage
{
    public const MINUTES_JOUR_MAX = 600;      // 10 heures par jour
    public const MINUTES_SEMAINE_MAX = 2880;  // 48 heures par semaine
    public const MINUTES_REPOS_MIN = 660;     // 11 heures entre deux journées
    public const MINUTES_PAUSE_MIN = 20;      // 20 minutes au-delà de 6 heures de travail
    public const MINUTES_AVANT_PAUSE = 360;   // 6 heures

    public function __construct(private readonly Pointages $pointages)
    {
    }

    /**
     * @return list<array{niveau: string, jour: ?\DateTimeImmutable, texte: string}>
     */
    public function pourLaSemaine(Intervenant $intervenant, \DateTimeImmutable $lundi): array
    {
        $alertes = [];
        $journees = [];
        $aujourdhui = new \DateTimeImmutable('today');

        for ($i = 0; $i < 7; ++$i) {
            $jour = $lundi->modify("+$i days")->setTime(0, 0);
            $journees[$i] = $this->pointages->journee($intervenant, $jour) + ['jour' => $jour];
        }

        foreach ($journees as $i => $journee) {
            $jour = $journee['jour'];

            // Une journée en cours n'est pas un oubli : on n'alerte qu'à partir du lendemain
            if ($journee['arrivee'] && !$journee['depart'] && $jour < $aujourdhui) {
                $alertes[] = $this->alerte($jour, "Départ non pointé le {$this->leJour($jour)}.");
            }

            if ($journee['minutes'] > self::MINUTES_JOUR_MAX) {
                $alertes[] = $this->alerte($jour, \sprintf(
                    '%s : %s travaillées, au-delà de la limite de 10 h par jour.',
                    ucfirst($this->leJour($jour)),
                    $this->duree($journee['minutes']),
                ));
            }

            if ($journee['minutes'] > self::MINUTES_AVANT_PAUSE && $journee['pause'] < self::MINUTES_PAUSE_MIN) {
                $alertes[] = $this->alerte($jour, \sprintf(
                    '%s : %s de pause pour %s travaillées, le minimum est de 20 minutes au-delà de 6 h.',
                    ucfirst($this->leJour($jour)),
                    $this->duree($journee['pause']),
                    $this->duree($journee['minutes']),
                ));
            }

            $veille = $journees[$i - 1] ?? null;

            if ($veille && $veille['depart'] && $journee['arrivee']) {
                $repos = (int) round(($journee['arrivee']->getTimestamp() - $veille['depart']->getTimestamp()) / 60);

                if ($repos < self::MINUTES_REPOS_MIN) {
                    $alertes[] = $this->alerte($jour, \sprintf(
                        'Seulement %s de repos entre le %s et le %s, le minimum est de 11 h.',
                        $this->duree($repos),
                        $this->leJour($veille['jour']),
                        $this->leJour($jour),
                    ));
                }
            }
        }

        $semaine = $this->pointages->semaine($intervenant, $lundi);

        if ($semaine['travaillees'] > self::MINUTES_SEMAINE_MAX) {
            $alertes[] = $this->alerte(null, \sprintf(
                '%s sur la semaine, au-delà de la limite de 48 h.',
                $this->duree($semaine['travaillees']),
            ));
        } elseif ($semaine['ecart'] > 0) {
            $alertes[] = [
                'niveau' => 'info',
                'jour' => null,
                'texte' => \sprintf('%s au-delà du contrat cette semaine.', $this->duree($semaine['ecart'])),
            ];
        }

        return $alertes;
    }

    public function duree(int $minutes): string
    {
        return \sprintf('%d h %02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return array{niveau: string, jour: ?\DateTimeImmutable, texte: string} */
    private function alerte(?\DateTimeImmutable $jour, string $texte): array
    {
        return ['niveau' => 'alerte', 'jour' => $jour, 'texte' => $texte];
    }

    private function leJour(\DateTimeImmutable $jour): string
    {
        $jours = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

        return $jours[(int) $jour->format('N') - 1].' '.$jour->format('d/m');
    }
}
