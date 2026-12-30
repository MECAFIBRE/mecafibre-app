<?php

namespace App\Controller\Admin;

use App\Entity\Intervention;
use App\Repository\DeclarationChantierRepository;
use App\Repository\InterventionRepository;
use App\Repository\TicketRepository;
use App\Service\Normalisation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Temps passé bateau par bateau, d'après les interventions terminées. */
class HeuresBateauController extends AbstractController
{
    #[Route('/admin/heures/bateaux', name: 'admin_heures_bateaux', methods: ['GET'])]
    public function __invoke(
        Request $request,
        TicketRepository $tickets,
        DeclarationChantierRepository $declarations,
        InterventionRepository $interventions,
    ): Response {
        $annees = array_values(array_unique([
            ...$tickets->anneesTerminees(),
            ...array_map(static fn (Intervention $i) => (int) $i->getJour()->format('Y'), $interventions->sansTicket()),
        ]));
        rsort($annees);
        $choix = $request->query->get('annee', 'tout');
        $annee = ctype_digit((string) $choix) ? (int) $choix : null;

        $lignes = $this->avecInterventions($tickets->heuresParBateau($annee), $interventions->sansTicket($annee));

        return $this->render('admin/heures/bateaux.html.twig', [
            'lignes' => $lignes,
            'total' => array_sum(array_column($lignes, 'minutes')),
            'annees' => $annees,
            'annee' => $annee,
            // Les chantiers déclarés ne portent pas de bateau structuré : ils sont listés à part
            'chantiers' => $declarations->acceptees($annee),
        ]);
    }

    /**
     * Ajoute les interventions saisies sans ticket. Celles qui viennent d'un ticket sont déjà comptées par lui.
     *
     * @param list<array{bateau: string, minutes: int, interventions: int, derniere: ?string}> $lignes
     * @param list<Intervention>                                                              $interventions
     *
     * @return list<array{bateau: string, minutes: int, interventions: int, derniere: ?string}>
     */
    private function avecInterventions(array $lignes, array $interventions): array
    {
        foreach ($interventions as $intervention) {
            $nom = (string) $intervention->getNavire()->getNom();
            $rang = array_find_key($lignes, static fn (array $ligne) => Normalisation::texte($ligne['bateau']) === Normalisation::texte($nom));

            if (null === $rang) {
                $rang = \count($lignes);
                $lignes[] = ['bateau' => $nom, 'minutes' => 0, 'interventions' => 0, 'derniere' => null];
            }

            $lignes[$rang]['minutes'] += (int) $intervention->getMinutes();
            ++$lignes[$rang]['interventions'];
            $lignes[$rang]['derniere'] = max((string) $lignes[$rang]['derniere'], $intervention->getJour()->format('Y-m-d H:i:s'));
        }

        usort($lignes, static fn (array $a, array $b) => $b['minutes'] <=> $a['minutes']);

        return $lignes;
    }
}
