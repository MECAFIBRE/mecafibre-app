<?php

namespace App\Controller\Admin;

use App\Entity\DeclarationChantier;
use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Entity\PointageSecours;
use App\Repository\DeclarationChantierRepository;
use App\Repository\IntervenantRepository;
use App\Repository\PointageSecoursRepository;
use App\Service\AlertesPointage;
use App\Service\DeclarationsChantier;
use App\Service\Pointages;
use App\Service\PointagesSecours;
use App\Service\ValidationsSemaine;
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
        private readonly ValidationsSemaine $validations,
    ) {
    }

    #[Route('/{intervenant}/valider', name: 'valider', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function valider(Intervenant $intervenant, Request $request, PointageSecoursRepository $secours): Response
    {
        $lundi = $this->lundiDemande($request);

        if (!$this->validations->validable($lundi)) {
            $this->addFlash('erreur', "Cette semaine n'est pas terminée : attendez lundi prochain pour la valider.");
        } elseif ($secours->enAttentePour($intervenant, $lundi, $lundi->modify('+7 days'))) {
            $this->addFlash('erreur', \sprintf('Acceptez ou refusez d\'abord les pointages de secours de %s pour cette semaine.', $intervenant->getPrenom()));
        } else {
            $validation = $this->validations->validerParLAdmin($intervenant, $lundi, (string) $this->getUser()?->getUserIdentifier());
            $this->addFlash('succes', $validation->getMinutesRepos() > 0
                ? \sprintf('Semaine validée. %s de repos compensateur créditées à %s.', $this->alertes->duree($validation->getMinutesRepos()), $intervenant->getPrenom())
                : \sprintf('Semaine de %s validée.', $intervenant->getPrenom()));
        }

        return $this->redirectToRoute('admin_heures_semaine', ['lundi' => $lundi->format('Y-m-d')], Response::HTTP_SEE_OTHER);
    }

    #[Route('', name: 'semaine', methods: ['GET'])]
    public function semaine(Request $request, IntervenantRepository $intervenants, DeclarationChantierRepository $chantiers, PointageSecoursRepository $secours): Response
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
                'validation' => $this->validations->pour($salarie, $lundi),
                'repos_acquis' => $this->validations->minutesReposAcquises($salarie),
                'mois' => $this->pointages->minutesTravaillees($salarie, $debutMois = $lundi->modify('first day of this month')->setTime(0, 0), $debutMois->modify('+1 month')),
                'annee' => $this->pointages->minutesTravaillees($salarie, $debutAnnee = $lundi->setDate((int) $lundi->format('Y'), 1, 1)->setTime(0, 0), $debutAnnee->modify('+1 year')),
            ];
        }

        return $this->render('admin/heures/semaine.html.twig', [
            'lundi' => $lundi,
            'lignes' => $lignes,
            'precedente' => $lundi->modify('-7 days'),
            'suivante' => $lundi->modify('+7 days'),
            'validable' => $this->validations->validable($lundi),
            'chantiers' => $chantiers->enAttente(),
            'secours' => $secours->enAttente(),
            'mois_affiche' => $lundi->modify('first day of this month'),
        ]);
    }

    #[Route('/chantiers/{declaration}/decider', name: 'chantier_decider', requirements: ['declaration' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function deciderChantier(
        DeclarationChantier $declaration,
        Request $request,
        DeclarationsChantier $declarations,
    ): Response {
        $responsable = (string) $this->getUser()?->getUserIdentifier();

        if ('accepter' === $request->getPayload()->get('decision')) {
            $declarations->accepter($declaration, $responsable);
            $this->addFlash('succes', \sprintf(
                'Heures de chantier acceptées : %s pour %s.',
                $this->alertes->duree($declaration->minutesTravaillees()),
                $declaration->getIntervenant()->getPrenom(),
            ));
        } else {
            $raison = trim((string) $request->getPayload()->get('raison'));

            if ('' === $raison) {
                $this->addFlash('erreur', 'Indiquez pourquoi vous refusez : le salarié doit pouvoir corriger.');
            } else {
                $declarations->refuser($declaration, $responsable, $raison);
                $this->addFlash('succes', 'Déclaration refusée.');
            }
        }

        return $this->redirectToRoute('admin_heures_semaine', [
            'lundi' => $declaration->getJour()->modify('monday this week')->format('Y-m-d'),
        ], Response::HTTP_SEE_OTHER);
    }

    #[Route('/secours/{secours}/decider', name: 'secours_decider', requirements: ['secours' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function deciderSecours(PointageSecours $secours, Request $request, PointagesSecours $gestion): Response
    {
        $responsable = (string) $this->getUser()?->getUserIdentifier();
        $lundi = $secours->getMoment()->modify('monday this week')->setTime(0, 0);
        $raison = trim($request->getPayload()->getString('raison'));

        if (!$secours->enAttente()) {
            $this->addFlash('erreur', 'Ce pointage a déjà été traité.');
        } elseif ('accepter' === $request->getPayload()->getString('decision')) {
            $gestion->accepter($secours, $responsable);
            $this->addFlash('succes', \sprintf('Pointage de %s accepté.', $secours->getIntervenant()->getPrenom()));

            if ($this->validations->pour($secours->getIntervenant(), $lundi)?->valideeParLAdmin()) {
                $this->addFlash('erreur', 'Cette semaine était déjà validée : son total et le repos crédité ne changent pas.');
            }
        } elseif ('' === $raison) {
            $this->addFlash('erreur', 'Indiquez pourquoi vous refusez ce pointage.');
        } else {
            $gestion->refuser($secours, $responsable, $raison);
            $this->addFlash('succes', 'Pointage refusé.');
        }

        return $this->redirectToRoute('admin_heures_semaine', ['lundi' => $lundi->format('Y-m-d')], Response::HTTP_SEE_OTHER);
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
