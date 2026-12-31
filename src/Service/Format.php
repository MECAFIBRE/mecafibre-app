<?php

namespace App\Service;

use Symfony\Component\Clock\ClockInterface;

/** Dates et durées en français, sans dépendre de l'extension intl du serveur. */
class Format
{
    private const JOURS = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    private const MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /** @param list<string> $noms « Alix, Nora et Mikel » */
    public static function liste(array $noms): string
    {
        $dernier = (string) array_pop($noms);

        return [] === $noms ? $dernier : implode(', ', $noms).' et '.$dernier;
    }

    public function duree(?int $minutes): string
    {
        if (null === $minutes) {
            return '';
        }

        if ($minutes >= Planning::MINUTES_PAR_JOUR && 0 === $minutes % Planning::MINUTES_PAR_JOUR) {
            $jours = intdiv($minutes, Planning::MINUTES_PAR_JOUR);

            return 1 === $jours ? '1 journée' : "$jours jours";
        }

        $heures = intdiv($minutes, 60);
        $reste = $minutes % 60;

        return match (true) {
            0 === $heures => "$reste min",
            0 === $reste => "$heures h",
            default => \sprintf('%d h %02d', $heures, $reste),
        };
    }

    /** Compteur d'heures travaillées : toujours en heures, jamais converti en journées. */
    public function heures(?int $minutes): string
    {
        return \sprintf('%s%d h %02d', $minutes < 0 ? '-' : '', intdiv(abs((int) $minutes), 60), abs((int) $minutes) % 60);
    }

    /** « 12,5 jours » */
    public function jours(float $nombre): string
    {
        $texte = str_replace('.', ',', (string) round($nombre, 2));

        return $texte.(abs($nombre) < 2 ? ' jour' : ' jours');
    }

    public function mois(\DateTimeInterface $date): string
    {
        return \sprintf('%s %d', self::MOIS[$date->format('n')], $date->format('Y'));
    }

    public function jour(\DateTimeInterface $date): string
    {
        return \sprintf('%s %d %s', self::JOURS[$date->format('N')], $date->format('j'), self::MOIS[$date->format('n')]);
    }

    /** « 12 août 2026 » */
    public function date(\DateTimeInterface $date): string
    {
        return \sprintf('%d %s %d', $date->format('j'), self::MOIS[$date->format('n')], $date->format('Y'));
    }

    public function heure(\DateTimeInterface $date): string
    {
        return $date->format('G').' h'.('00' === $date->format('i') ? '' : ' '.$date->format('i'));
    }

    public function depuis(\DateTimeInterface $date): string
    {
        $minutes = intdiv($this->clock->now()->getTimestamp() - $date->getTimestamp(), 60);

        return match (true) {
            $minutes < 1 => "à l'instant",
            $minutes < 60 => "il y a $minutes min",
            $minutes < 1440 => \sprintf('il y a %d h', intdiv($minutes, 60)),
            default => \sprintf('il y a %d j', intdiv($minutes, 1440)),
        };
    }
}
