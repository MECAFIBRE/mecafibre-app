<?php

namespace App\Controller;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\GestionTickets;
use App\Service\Tablette;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Tickets de l'atelier. Sur la tablette, on y arrive par le menu (PointageController), code tapé ;
 * avec un compte, chacun touche son prénom.
 * Un intervenant ne voit et ne modifie que ses propres tickets.
 */
#[Route('/atelier', name: 'atelier_', requirements: ['intervenant' => Requirement::DIGITS, 'ticket' => Requirement::DIGITS])]
class AtelierController extends AbstractController
{
    public function __construct(
        private readonly GestionTickets $gestion,
        private readonly TicketRepository $tickets,
        private readonly ClockInterface $clock,
        private readonly Tablette $tablette,
    ) {
    }

    #[Route('', name: 'accueil', methods: ['GET'])]
    public function accueil(IntervenantRepository $intervenants, Request $request): Response
    {
        if ($this->tablette->estReconnue($request)) {
            return $this->redirectToRoute('pointage_accueil');
        }

        $equipe = [];

        foreach ($intervenants->actifs() as $intervenant) {
            $equipe[] = ['intervenant' => $intervenant, 'a_faire' => \count($this->taches($intervenant)["Aujourd'hui"])];
        }

        return $this->render('atelier/accueil.html.twig', ['equipe' => $equipe]);
    }

    #[Route('/{intervenant}', name: 'taches', methods: ['GET'])]
    public function listeTaches(#[MapEntity(mapping: ['intervenant' => 'id'])] Intervenant $intervenant, Request $request): Response
    {
        $this->verifierPersonne($intervenant, $request);

        return $this->render('atelier/taches.html.twig', [
            'intervenant' => $intervenant,
            'groupes' => $this->taches($intervenant),
            'aujourdhui' => $this->clock->now()->format('Y-m-d'),
            'menu' => $this->tablette->estReconnue($request) && $intervenant->peutPointer(),
        ]);
    }

    /** Une page par question, pour n'avoir jamais qu'une chose à faire à l'écran. */
    #[Route('/{intervenant}/tickets/{ticket}/{etape}', name: 'ticket', requirements: ['etape' => 'choix|temps|blocage|note|termine|bloque|note-ajoutee'], defaults: ['etape' => 'choix'], methods: ['GET'])]
    public function ticket(
        #[MapEntity(mapping: ['intervenant' => 'id'])] Intervenant $intervenant,
        #[MapEntity(mapping: ['ticket' => 'id'])] Ticket $ticket,
        string $etape,
        Request $request,
    ): Response {
        $this->verifierPersonne($intervenant, $request);
        $this->verifierAttribution($intervenant, $ticket);

        return $this->render('atelier/ticket.html.twig', ['route_photo' => $this->tablette->estReconnue($request) ? 'photo_client_atelier' : 'photo_client', 'intervenant' => $intervenant, 'ticket' => $ticket, 'etape' => $etape]);
    }

    /** Fiche papier du mécanicien. « imprimer » ouvre l'impression dès l'affichage. */
    #[Route('/{intervenant}/tickets/{ticket}/impression', name: 'impression', methods: ['GET'])]
    public function impression(
        #[MapEntity(mapping: ['intervenant' => 'id'])] Intervenant $intervenant,
        #[MapEntity(mapping: ['ticket' => 'id'])] Ticket $ticket,
        Request $request,
    ): Response {
        $this->verifierPersonne($intervenant, $request);
        $this->verifierAttribution($intervenant, $ticket);

        return $this->render('atelier/impression.html.twig', [
            'intervenant' => $intervenant,
            'ticket' => $ticket,
            'automatique' => $request->query->getBoolean('imprimer'),
            'maintenant' => $this->clock->now(),
            'route_photo' => $this->tablette->estReconnue($request) ? 'photo_client_atelier' : 'photo_client',
        ]);
    }

    #[Route('/{intervenant}/tickets/{ticket}/{action}', name: 'action', requirements: ['action' => 'demarrer|terminer|bloquer|noter|annuler'], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function action(
        #[MapEntity(mapping: ['intervenant' => 'id'])] Intervenant $intervenant,
        #[MapEntity(mapping: ['ticket' => 'id'])] Ticket $ticket,
        string $action,
        Request $request,
    ): Response {
        $this->verifierPersonne($intervenant, $request);
        $this->verifierAttribution($intervenant, $ticket);
        $auteur = (string) $intervenant->getPrenom();
        $saisie = $request->getPayload();

        if ('noter' === $action) {
            $texte = trim($saisie->getString('texte'));

            if ('' === $texte) {
                return $this->vers($intervenant, $ticket, 'note');
            }

            $this->gestion->noter($ticket, $texte, $auteur);

            return $this->vers($intervenant, $ticket, 'note-ajoutee');
        }

        $fini = $ticket->affectationDe($intervenant)->isFini();

        // « Je me suis trompé » : une tâche terminée ou bloquée redevient en cours
        $transition = 'annuler' === $action
            ? ($fini ? 'reprendre' : 'demarrer')
            : $action;

        if ('reprendre' !== $transition && ($fini || !$this->gestion->peut($ticket, $transition))) {
            $this->addFlash('info', 'Cette tâche a changé entre-temps.');

            return $this->vers($intervenant, $ticket);
        }

        switch ($transition) {
            case 'demarrer':
                $premiereFois = Ticket::STATUT_PLANIFIE === $ticket->getStatut();
                $this->gestion->demarrer($ticket, $auteur);

                if ($premiereFois) {
                    return $this->redirectToRoute('atelier_impression', ['intervenant' => $intervenant->getId(), 'ticket' => $ticket->getId(), 'imprimer' => 1], Response::HTTP_SEE_OTHER);
                }

                return $this->vers($intervenant, $ticket);
            case 'reprendre':
                $this->gestion->reprendre($ticket, $intervenant, $auteur);

                return $this->vers($intervenant, $ticket);
            case 'terminer':
                $minutes = $saisie->getInt('minutes');

                if ($minutes < 1 || $minutes > 60000) {
                    return $this->vers($intervenant, $ticket, 'temps');
                }

                $this->gestion->finir($ticket, $intervenant, $minutes, $auteur);

                return $this->vers($intervenant, $ticket, 'termine');
            default:
                $motif = $saisie->getString('motif');

                if (!isset(Ticket::MOTIFS_STANDBY[$motif])) {
                    return $this->vers($intervenant, $ticket, 'blocage');
                }

                $this->gestion->bloquer($ticket, $motif, $auteur);

                return $this->vers($intervenant, $ticket, 'bloque');
        }
    }

    /** @return array<string, list<Ticket>> */
    private function taches(Intervenant $intervenant): array
    {
        $groupes = ["Aujourd'hui" => [], 'En stand-by' => [], 'Ensuite' => [], 'Terminé' => []];
        $finDuJour = $this->clock->now()->setTime(23, 59, 59);

        foreach ($this->tickets->pourAtelier($intervenant, $this->clock->now()->modify('-1 day')->setTime(0, 0)) as $ticket) {
            $groupe = match (true) {
                $ticket->affectationDe($intervenant)->isFini() => 'Terminé',
                Ticket::STATUT_STANDBY === $ticket->getStatut() => 'En stand-by',
                Ticket::STATUT_EN_COURS === $ticket->getStatut(), $ticket->getDebutPrevu() <= $finDuJour => "Aujourd'hui",
                default => 'Ensuite',
            };
            $groupes[$groupe][] = $ticket;
        }

        return $groupes;
    }

    /** Sur la tablette, celui qui a un code personnel doit l'avoir tapé pour ouvrir ses tickets. */
    private function verifierPersonne(Intervenant $intervenant, Request $request): void
    {
        if (!$this->tablette->estReconnue($request)) {
            return;
        }

        if (!$intervenant->isActif()) {
            throw $this->createNotFoundException();
        }

        if ($intervenant->peutPointer()) {
            $this->tablette->exigerCode($request, $intervenant, $request->isMethod('POST'));
        }
    }

    private function verifierAttribution(Intervenant $intervenant, Ticket $ticket): void
    {
        if (null === $ticket->affectationDe($intervenant)) {
            throw $this->createNotFoundException();
        }
    }

    private function vers(Intervenant $intervenant, Ticket $ticket, string $etape = 'choix'): Response
    {
        return $this->redirectToRoute('atelier_ticket', ['intervenant' => $intervenant->getId(), 'ticket' => $ticket->getId(), 'etape' => $etape], Response::HTTP_SEE_OTHER);
    }
}
