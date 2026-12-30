<?php

namespace App\Controller\Admin;

use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Repository\IntervenantRepository;
use App\Service\AlertesPointage;
use App\Service\Pointages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Suivi des heures de l'équipe, semaine par semaine. */
#[Route('/admin/heures', name: 'admin_heures_', requirements: ['intervenant' => Requirement::DIGITS, 'pointage' => Requirement::DIGITS])]
class HeuresController extends AbstractController
{
    public function __construct(
        private readonly Pointages $pointages,
        private readonly AlertesPointage $alertes,
    ) {
    }

    #[Route('', name: 'semaine', methods: ['GET'])]
    public function semaine(Request $request, IntervenantRepository $intervenants): Response
    {
        $lundi = $this->lundiDemande($request);
        $equipe = array_filter(
            $intervenants->findBy(['actif' => true], ['prenom' => 'ASC']),
            static fn (Intervenant $i) => $i->estSalarie(),
        );

        $lignes = [];

        foreach ($equipe as $salarie) {
            $lignes[] = [
                'intervenant' => $salarie,
                'semaine' => $this->pointages->semaine($salarie, $lundi),
                'journees' => $this->joursDeLaSemaine($salarie, $lundi),
                'alertes' => $this->alertes->pourLaSemaine($salarie, $lundi),
            ];
        }

        return $this->render('admin/heures/semaine.html.twig', [
            'lundi' => $lundi,
            'lignes' => $lignes,
            'precedente' => $lundi->modify('-7 days'),
            'suivante' => $lundi->modify('+7 days'),
        ]);
    }

    #[Route('/{intervenant}/{pointage}/corriger', name: 'corriger', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function corriger(Intervenant $intervenant, Pointage $pointage, Request $request): Response
    {
        $heure = trim((string) $request->getPayload()->get('heure'));
        $motif = trim((string) $request->getPayload()->get('motif'));

        if ($pointage->getIntervenant() !== $intervenant) {
            $this->addFlash('erreur', 'Ce pointage ne correspond pas à ce salarié.');
        } elseif ('' === $motif) {
            $this->addFlash('erreur', 'Indiquez le motif de la correction : il reste dans l\'historique.');
        } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) {
            $this->addFlash('erreur', "L'heure doit être au format 08:30.");
        } else {
            $jour = $pointage->getMoment()->format('Y-m-d');
            $this->pointages->corriger(
                $pointage,
                new \DateTimeImmutable("$jour $heure"),
                (string) $this->getUser()?->getUserIdentifier(),
                $motif,
            );
            $this->addFlash('succes', 'Correction enregistrée. Le pointage d\'origine reste visible dans l\'historique.');
        }

        return $this->redirectToRoute('admin_heures_semaine', [
            'lundi' => $pointage->getMoment()->modify('monday this week')->format('Y-m-d'),
        ], Response::HTTP_SEE_OTHER);
    }

    /** @return list<array<string, mixed>> */
    private function joursDeLaSemaine(Intervenant $salarie, \DateTimeImmutable $lundi): array
    {
        $journees = [];

        for ($i = 0; $i < 7; ++$i) {
            $jour = $lundi->modify("+$i days")->setTime(0, 0);
            $journees[] = $this->pointages->journee($salarie, $jour) + ['jour' => $jour];
        }

        return $journees;
    }

    private function lundiDemande(Request $request): \DateTimeImmutable
    {
        $demande = (string) $request->query->get('lundi', '');
        $lundi = \DateTimeImmutable::createFromFormat('Y-m-d', $demande) ?: new \DateTimeImmutable();

        return $lundi->modify('monday this week')->setTime(0, 0);
    }
}
