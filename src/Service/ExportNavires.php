<?php

namespace App\Service;

use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/** Liste des navires en CSV pour l'atelier, historique d'un navire en PDF à remettre au client. */
class ExportNavires
{
    public function __construct(
        private readonly Historique $historique,
        private readonly Environment $twig,
        private readonly ClockInterface $clock,
        private readonly Filesystem $fichiers,
        #[Autowire('%kernel.cache_dir%/pdf')]
        private readonly string $cache,
    ) {
    }

    /** @param iterable<Navire> $navires Mêmes titres que le fichier d'import, plus la situation */
    public function csv(iterable $navires): string
    {
        $flux = fopen('php://temp', 'r+');
        // Sans cette marque, Excel lit mal les accents
        fwrite($flux, "\u{FEFF}");
        $this->ecrire($flux, [...array_values(ImportClients::COLONNES), 'Situation']);

        foreach ($navires as $navire) {
            $moteur = $navire->getMoteurs()->first() ?: null;
            $proprietaires = $navire->getProprietaires();
            $joindre = static fn (\Closure $lire) => implode(' / ', array_filter(array_map($lire, $proprietaires)));
            $this->ecrire($flux, [
                $navire->getNom(), $navire->getImmatriculation(), $navire->getTypeLibelle(), $navire->getConstructeur(), $navire->getModele(), $navire->getAnnee(),
                $navire->getLongueur(), trim($moteur?->getMarque().' '.$moteur?->getModele()), $moteur?->getHeures(), $navire->getPort(), $navire->getPonton(), $navire->getPlace(),
                $joindre(static fn (Proprietaire $p) => $p->getNom()), $joindre(static fn (Proprietaire $p) => $p->getTelephone()),
                $joindre(static fn (Proprietaire $p) => $p->getEmail()), $joindre(static fn (Proprietaire $p) => $p->getAdresse()),
                $navire->getNotes(), $navire->getSituationLibelle(),
            ]);
        }

        return (string) stream_get_contents($flux, offset: 0);
    }

    public function pdf(Navire $navire): string
    {
        $this->fichiers->mkdir($this->cache);
        $pdf = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'fontCache' => $this->cache, 'tempDir' => $this->cache, 'isRemoteEnabled' => false, 'chroot' => $this->cache]));
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->pagePdf($navire));
        $pdf->render();

        return (string) $pdf->output();
    }

    public function pagePdf(Navire $navire): string
    {
        // Le texte d'un ticket est écrit par un client : seul ce que l'admin a validé est montré en entier
        $lignes = array_filter($this->historique->pourNavire($navire), static fn (array $ligne) => null !== $ligne['intervention'] || Ticket::STATUT_TERMINE === $ligne['ticket']->getStatut());

        return $this->twig->render('admin/navire/historique.pdf.html.twig', ['navire' => $navire, 'lignes' => $lignes, 'date' => $this->clock->now()]);
    }

    /**
     * @param resource                $flux
     * @param list<string|int|null> $cellules
     */
    private function ecrire($flux, array $cellules): void
    {
        // Un tableur exécuterait comme une formule un texte qui commence par un de ces signes
        fputcsv($flux, array_map(static fn (string|int|null $c) => preg_replace('/^(?=[=+\-@\t\r])/', "'", (string) $c), $cellules), ';', escape: '');
    }
}
