<?php

namespace App\Service;

use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/** Fabrique les fichiers à télécharger, sans rien connaître de leur contenu. */
class Documents
{
    public function __construct(
        private readonly Filesystem $fichiers,
        #[Autowire('%kernel.cache_dir%/pdf')]
        private readonly string $cache,
    ) {
    }

    public function pdf(string $html): string
    {
        $this->fichiers->mkdir($this->cache);
        $pdf = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'fontCache' => $this->cache, 'tempDir' => $this->cache, 'isRemoteEnabled' => false, 'chroot' => $this->cache]));
        $pdf->setPaper('A4');
        $pdf->loadHtml($html);
        $pdf->render();

        return (string) $pdf->output();
    }

    /** @param iterable<list<string|int|null>> $lignes */
    public function csv(iterable $lignes): string
    {
        $flux = fopen('php://temp', 'r+');
        // Sans cette marque, Excel lit mal les accents
        fwrite($flux, "\u{FEFF}");

        foreach ($lignes as $cellules) {
            // Un tableur exécuterait comme une formule un texte qui commence par un de ces signes. Un nombre négatif reste un nombre
            fputcsv($flux, array_map(static fn (string|int|null $c) => preg_replace('/^(?!-\d+(,\d+)?$)(?=[=+\-@\t\r])/D', "'", (string) $c), $cellules), ';', escape: '');
        }

        return (string) stream_get_contents($flux, offset: 0);
    }
}
