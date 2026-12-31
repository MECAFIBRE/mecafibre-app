<?php

namespace App\Controller;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Repository\DemandeCongeRepository;
use App\Service\Conges;
use App\Service\Tablette;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Congés sur la tablette : solde et demandes du salarié qui a tapé son code, jamais ceux des autres. */
#[Route('/atelier/pointage/{intervenant}/conges', name: 'conges_', requirements: ['intervenant' => Requirement::DIGITS, 'demande' => Requirement::DIGITS])]
class CongesController extends AbstractController
{
    public function __construct(
        private readonly Tablette $tablette,
        private readonly Conges $conges,
        private readonly DemandeCongeRepository $demandes,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'accueil', methods: ['GET'])]
    public function accueil(Intervenant $intervenant, Request $request): Response
    {
        $this->tablette->exigerCode($request, $intervenant);
        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $demandes = $this->demandes->dernieresPour($intervenant);

        $reponse = $this->render('atelier/pointage/conges.html.twig', [
            'intervenant' => $intervenant,
            'aujourdhui' => $aujourdhui,
            'regles' => $this->conges->regles(),
            'solde' => $this->conges->solde($intervenant),
            'minutes_repos' => $this->conges->minutesRepos($intervenant),
            'demandes' => $demandes,
            'absents' => array_filter(
                $this->demandes->entre($aujourdhui, $aujourdhui->modify('+3 months')),
                static fn (DemandeConge $d) => $d->getIntervenant() !== $intervenant,
            ),
        ]);

        $this->demandes->marquerVues($intervenant);

        return $reponse;
    }

    #[Route('/demander', name: 'demander', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function demander(Intervenant $intervenant, Request $request, ValidatorInterface $validateur): Response
    {
        $this->tablette->exigerCode($request, $intervenant, saisie: true);
        $saisie = $request->getPayload();
        $type = $saisie->getString('type');

        $demande = (new DemandeConge())
            ->setIntervenant($intervenant)
            ->setType($type)
            ->setDebut($this->date($saisie->getString('debut')))
            ->setFin($this->date($saisie->getString('fin')));

        $erreurs = $validateur->validate($demande);
        $erreur = match (true) {
            !isset(DemandeConge::TYPES_DEMANDE[$type]) => 'Choisissez le type de congé.',
            \count($erreurs) > 0 => $erreurs[0]->getMessage(),
            $demande->getDebut() < $this->clock->now()->setTime(0, 0) => 'Le premier jour est déjà passé : voyez avec un responsable.',
            default => $this->conges->obstacle($demande),
        };

        if (null !== $erreur) {
            $this->addFlash('erreur', $erreur);

            return $this->retour($intervenant);
        }

        $this->conges->deposer($demande);
        $this->addFlash('succes', \sprintf('Demande envoyée : %s. Un responsable doit la valider.', $this->conges->decompte($demande)));

        if ($this->conges->depasseLeSolde($demande)) {
            $this->addFlash('info', 'Elle dépasse votre solde : le responsable en est prévenu.');
        }

        return $this->retour($intervenant);
    }

    #[Route('/{demande}/retirer', name: 'retirer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function retirer(
        #[MapEntity(id: 'intervenant')] Intervenant $intervenant,
        #[MapEntity(id: 'demande')] DemandeConge $demande,
        Request $request,
    ): Response {
        $this->tablette->exigerCode($request, $intervenant, saisie: true);

        if ($demande->getIntervenant() !== $intervenant) {
            throw $this->createNotFoundException();
        }

        if ($demande->enAttente()) {
            $this->conges->decider($demande, DemandeConge::ANNULEE, (string) $intervenant->getPrenom());
            $this->addFlash('succes', 'Demande retirée.');
        } else {
            $this->addFlash('erreur', 'Cette demande a déjà reçu une réponse : voyez avec un responsable.');
        }

        return $this->retour($intervenant);
    }

    private function date(string $texte): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $texte);

        return $date && $date->format('Y-m-d') === $texte ? $date : null;
    }

    private function retour(Intervenant $intervenant): Response
    {
        return $this->redirectToRoute('conges_accueil', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
    }
}
