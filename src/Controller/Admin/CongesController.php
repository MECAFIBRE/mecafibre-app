<?php

namespace App\Controller\Admin;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Form\AbsenceType;
use App\Form\ReglesCongesType;
use App\Form\SoldeCongesType;
use App\Repository\DemandeCongeRepository;
use App\Repository\IntervenantRepository;
use App\Service\Conges;
use App\Service\JoursOuvres;
use App\Service\Planning;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Demandes de congés, soldes et calendrier des absences. */
#[Route('/admin/conges', name: 'admin_conge_', requirements: ['id' => Requirement::DIGITS])]
class CongesController extends AbstractController
{
    public function __construct(
        private readonly Conges $conges,
        private readonly DemandeCongeRepository $demandes,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(Request $request, IntervenantRepository $intervenants, JoursOuvres $joursOuvres, Planning $planning): Response
    {
        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $mois = \DateTimeImmutable::createFromFormat('!Y-m', $request->query->getString('mois')) ?: $aujourdhui->modify('first day of this month');
        $equipe = array_filter($intervenants->actifs(), static fn (Intervenant $i) => $i->estSalarie());
        $attente = [];

        foreach ($this->demandes->enAttente() as $demande) {
            $attente[] = [
                'demande' => $demande,
                'depasse' => $this->conges->depasseLeSolde($demande),
                'collegues' => $this->conges->collegues($demande),
                'prevus' => $planning->pendant($demande->getIntervenant(), $demande->getDebut(), $demande->getFin()),
            ];
        }

        $soldes = [];

        foreach ($equipe as $salarie) {
            $soldes[] = ['intervenant' => $salarie, 'solde' => $this->conges->solde($salarie), 'repos' => $this->conges->minutesRepos($salarie)];
        }

        return $this->render('admin/conge/liste.html.twig', [
            'attente' => $attente,
            'soldes' => $soldes,
            'mois_affiche' => $mois,
            'jours' => $this->calendrier($mois, $joursOuvres),
            'absences' => $this->demandes->entre($mois, $mois->modify('last day of this month')),
            'a_venir' => $this->demandes->entre($aujourdhui, $aujourdhui->modify('+1 year')),
            'aujourdhui' => $aujourdhui,
        ]);
    }

    #[Route('/absence', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, IntervenantRepository $intervenants): Response
    {
        $demande = (new DemandeConge())->setIntervenant($intervenants->find($request->query->getInt('salarie')));
        $form = $this->createForm(AbsenceType::class, $demande)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (null === $obstacle = $this->conges->obstacle($demande)) {
                $this->conges->decider($demande, DemandeConge::ACCEPTEE, $this->responsable());
                $this->addFlash('succes', \sprintf('Absence de %s enregistrée : %s.', $demande->getIntervenant()->getPrenom(), $this->conges->decompte($demande)));

                return $this->redirectToRoute('admin_conge_liste', ['mois' => $demande->getDebut()->format('Y-m')], Response::HTTP_SEE_OTHER);
            }

            $form->addError(new FormError($obstacle));
        }

        return $this->render('admin/conge/formulaire.html.twig', [
            'form' => $form,
            'titre' => 'Saisir une absence',
            'aide' => "Elle est acceptée tout de suite. N'indiquez jamais de raison médicale : seul le type d'absence est enregistré.",
        ]);
    }

    #[Route('/{id}/decider', name: 'decider', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function decider(DemandeConge $demande, Request $request): Response
    {
        $raison = mb_substr(trim($request->getPayload()->getString('raison')), 0, 255);
        $prenom = $demande->getIntervenant()->getPrenom();

        if (!$demande->enAttente()) {
            $this->addFlash('erreur', 'Cette demande a déjà été traitée.');
        } elseif ('accepter' === $request->getPayload()->getString('decision')) {
            $this->conges->decider($demande, DemandeConge::ACCEPTEE, $this->responsable());
            $this->addFlash('succes', \sprintf('Congé de %s accepté.', $prenom));
        } elseif ('' === $raison) {
            $this->addFlash('erreur', 'Indiquez pourquoi vous refusez : le salarié verra cette réponse.');
        } else {
            $this->conges->decider($demande, DemandeConge::REFUSEE, $this->responsable(), $raison);
            $this->addFlash('succes', \sprintf('Demande de %s refusée.', $prenom));
        }

        return $this->redirectToRoute('admin_conge_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/annuler', name: 'annuler', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function annuler(DemandeConge $demande): Response
    {
        if (DemandeConge::ACCEPTEE === $demande->getStatut()) {
            $this->conges->decider($demande, DemandeConge::ANNULEE, $this->responsable());
            $this->addFlash('succes', \sprintf('Absence de %s annulée. Les jours sont rendus à son solde.', $demande->getIntervenant()->getPrenom()));
        }

        return $this->redirectToRoute('admin_conge_liste', ['mois' => $demande->getDebut()->format('Y-m')], Response::HTTP_SEE_OTHER);
    }

    #[Route('/solde/{id}', name: 'solde', methods: ['GET', 'POST'])]
    public function solde(Intervenant $intervenant, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SoldeCongesType::class, $intervenant, ['regles' => $this->conges->regles()])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('succes', \sprintf('Solde de %s enregistré.', $intervenant->getPrenom()));

            return $this->redirectToRoute('admin_conge_liste', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/conge/formulaire.html.twig', [
            'form' => $form,
            'titre' => 'Solde de départ de '.$intervenant->getPrenom(),
            'aide' => 'Après l\'enregistrement, comparez le solde affiché avec la dernière fiche de paie. Les jours s\'ajoutent ensuite chaque mois et les congés acceptés sont déduits.',
        ]);
    }

    #[Route('/reglages', name: 'reglages', methods: ['GET', 'POST'])]
    public function reglages(Request $request): Response
    {
        $regles = clone $this->conges->regles();
        $form = $this->createForm(ReglesCongesType::class, $regles)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->conges->regler($regles);
            $this->addFlash('succes', 'Règles des congés enregistrées. Les soldes sont recalculés.');

            return $this->redirectToRoute('admin_conge_liste', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/conge/formulaire.html.twig', [
            'form' => $form,
            'titre' => 'Règles des congés',
            'aide' => 'Les valeurs de départ sont celles du code du travail. Faites vérifier tout changement par votre comptable.',
        ]);
    }

    /** @return list<array{date: \DateTimeImmutable, travaille: bool}> */
    private function calendrier(\DateTimeImmutable $mois, JoursOuvres $joursOuvres): array
    {
        $jours = [];

        for ($jour = $mois; $jour < $mois->modify('+1 month'); $jour = $jour->modify('+1 day')) {
            $jours[] = ['date' => $jour, 'travaille' => $joursOuvres->estOuvre($jour)];
        }

        return $jours;
    }

    private function responsable(): string
    {
        return (string) $this->getUser()?->getUserIdentifier();
    }
}
