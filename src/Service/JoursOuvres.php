<?php

namespace App\Service;

/** Du lundi au vendredi, sauf jours fériés en France métropolitaine. */
final class JoursOuvres
{
    private const FERIES_FIXES = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];

    public function estFerie(\DateTimeImmutable $jour): bool
    {
        if (\in_array($jour->format('m-d'), self::FERIES_FIXES, true)) {
            return true;
        }

        $paques = $this->paques((int) $jour->format('Y'));

        // Lundi de Pâques, Ascension, lundi de Pentecôte
        foreach ([1, 39, 50] as $ecart) {
            if ($paques->modify("+$ecart days")->format('Y-m-d') === $jour->format('Y-m-d')) {
                return true;
            }
        }

        return false;
    }

    public function estOuvre(\DateTimeImmutable $jour): bool
    {
        return (int) $jour->format('N') < 6 && !$this->estFerie($jour);
    }

    /** Le jour donné s'il est ouvré, sinon le suivant. L'heure ne change pas. */
    public function prochain(\DateTimeImmutable $jour): \DateTimeImmutable
    {
        while (!$this->estOuvre($jour)) {
            $jour = $jour->modify('+1 day');
        }

        return $jour;
    }

    /** Algorithme de Meeus : easter_date() demande l'extension calendar, souvent absente. */
    private function paques(int $annee): \DateTimeImmutable
    {
        $a = $annee % 19;
        $b = intdiv($annee, 100);
        $c = $annee % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', $annee, intdiv($n, 31), $n % 31 + 1));
    }
}
