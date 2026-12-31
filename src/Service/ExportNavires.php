<?php

namespace App\Service;

use App\Entity\Navire;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use Symfony\Component\Clock\ClockInterface;
use Twig\Environment;

/** Liste des navires en CSV pour l'atelier, historique d'un navire en PDF à remettre au client. */
class ExportNavires
{
    public function __construct(
        private readonly Historique $historique,
        private readonly Environment $twig,
        private readonly ClockInterface $clock,
        private readonly Documents $documents,
    ) {
    }

    /** @param iterable<Navire> $navires Mêmes titres que le fichier d'import, plus la situation */
    public function csv(iterable $navires): string
    {
        $lignes = [[...array_values(ImportClients::COLONNES), 'Situation']];

        foreach ($navires as $navire) {
            $moteur = $navire->getMoteurs()->first() ?: null;
            $proprietaires = $navire->getProprietaires();
            $joindre = static fn (\Closure $lire) => implode(' / ', array_filter(array_map($lire, $proprietaires)));
            $lignes[] = [
                $navire->getNom(), $navire->getImmatriculation(), $navire->getTypeLibelle(), $navire->getConstructeur(), $navire->getModele(), $navire->getAnnee(),
                $navire->getLongueur(), trim($moteur?->getMarque().' '.$moteur?->getModele()), $moteur?->getHeures(), $navire->getPort(), $navire->getPonton(), $navire->getPlace(),
                $joindre(static fn (Proprietaire $p) => $p->getNom()), $joindre(static fn (Proprietaire $p) => $p->getTelephone()),
                $joindre(static fn (Proprietaire $p) => $p->getEmail()), $joindre(static fn (Proprietaire $p) => $p->getAdresse()),
                $navire->getNotes(), $navire->getSituationLibelle(),
            ];
        }

        return $this->documents->csv($lignes);
    }

    public function pdf(Navire $navire): string
    {
        return $this->documents->pdf($this->pagePdf($navire));
    }

    public function pagePdf(Navire $navire): string
    {
        // Le texte d'un ticket est écrit par un client : seul ce que l'admin a validé est montré en entier
        $lignes = array_filter($this->historique->pourNavire($navire), static fn (array $ligne) => null !== $ligne['intervention'] || Ticket::STATUT_TERMINE === $ligne['ticket']->getStatut());

        return $this->twig->render('admin/navire/historique.pdf.html.twig', ['navire' => $navire, 'lignes' => $lignes, 'date' => $this->clock->now()]);
    }
}
