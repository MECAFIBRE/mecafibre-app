<?php

namespace App\Controller\Admin;

use App\Entity\Demande;
use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Form\Planification;
use App\Form\PlanificationType;
use App\Form\TicketType;
use App\Repository\DemandeRepository;
use App\Repository\IntervenantRepository;
use App\Repository\InterventionRepository;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use App\Repository\TicketRepository;
use App\Service\Format;
use App\Service\GestionTickets;
use App\Service\JoursOuvres;
use App\Service\Planning;
use App\Service\Rapprochements;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/tickets', name: 'admin_ticket_')]
class TicketController extends AbstractController
{
    public function __construct(private readonly GestionTickets $gestion)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(
        TicketRepository $tickets,
        #[MapQueryParameter] string $statut = 'ouverts',
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] string $tri = 'urgents',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        if (!isset(Ticket::STATUTS[$statut]) && 'spam' !== $statut) {
            $statut = 'ouverts';
        }

        $page = max(1, $page);
        $resultat = $tickets->rechercher($statut, $q, $tri, $page);

        return $this->render('admin/ticket/liste.html.twig', [
            'tickets' => $resultat['tickets'],
            'total' => $resultat['total'],
            'pages' => max(1, (int) ceil($resultat['total'] / TicketRepository::PAR_PAGE)),
            'page' => $page,
            'nombres' => $tickets->compterParStatut(),
            'statut' => $statut,
            'q' => $q,
            'tri' => $tri,
        ]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, DemandeRepository $demandes, NavireRepository $navires, ProprietaireRepository $proprietaires, #[CurrentUser] Utilisateur $utilisateur, #[MapQueryParameter] ?int $demande = null): Response
    {
        $ticket = new Ticket();
        $origine = null === $demande ? null : $demandes->find($demande);

        if (null !== $origine) {
            [$prenom, $nom] = explode(' ', $origine->getNom().' ', 2);
            $ticket->setPrenom($prenom)->setNom(trim($nom))->setTelephone((string) $origine->getTelephone())->setEmail($origine->getEmail())
                ->setBateauModele($origine->getBateauModele())->setDescription((string) $origine->getMessage());
        }

        // Un choix effacé envoie une valeur vide
        $choix = $request->query->getString('client');
        $client = ctype_digit($choix) ? $proprietaires->find((int) $choix) : null;
        $sesNavires = null === $client ? [] : $navires->de($client);
        $choix = $request->query->getString('navire');
        $navire = ctype_digit($choix) ? $navires->find((int) $choix) : null;

        // Un client qui n'a qu'un bateau : il est proposé tout de suite, sauf si l'admin l'a écarté
        if (!$request->query->has('navire') && 1 === \count($sesNavires)) {
            $navire = $sesNavires[0];
        }

        $this->gestion->preremplir($ticket, $navire, $client);

        $form = $this->createForm(TicketType::class, $ticket, ['avec_pieces' => true])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $origine?->setStatut(Demande::STATUT_TRAITEE);
            $libelle = null === $origine ? 'Ticket créé' : \sprintf('Ticket créé depuis la demande %d', $origine->getId());
            $this->gestion->creer($ticket, (string) $utilisateur->getPrenomNom(), null === $navire ? $libelle : \sprintf('%s, relié au navire %s', $libelle, $navire->getNom()), $client);

            if (null !== $pieces = $ticket->getPiecesAttendues()) {
                $this->gestion->attendrePieces($ticket, $pieces, (string) $utilisateur->getPrenomNom());
            }

            return $this->redirectToRoute('admin_ticket_voir', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/ticket/formulaire.html.twig', [
            'form' => $form,
            'ticket' => $ticket,
            'demande' => $origine,
            'client' => $client,
            'clients' => $proprietaires->findBy(['effaceLe' => null], ['nomCompare' => 'ASC', 'id' => 'ASC']),
            'ses_navires' => $sesNavires,
        ]);
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Ticket $ticket, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(TicketType::class, $ticket)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('succes', 'Ticket modifié.');

            return $this->redirectToRoute('admin_ticket_voir', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/ticket/formulaire.html.twig', ['form' => $form, 'ticket' => $ticket]);
    }

    #[Route('/{id}', name: 'voir', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function voir(
        Ticket $ticket,
        Request $request,
        Planning $planning,
        Format $format,
        JoursOuvres $joursOuvres,
        ClockInterface $clock,
        IntervenantRepository $intervenants,
        #[CurrentUser] Utilisateur $utilisateur,
    ): Response {
        if (!$this->gestion->peut($ticket, 'planifier')) {
            return $this->render('admin/ticket/voir.html.twig', ['ticket' => $ticket, 'form' => null]);
        }

        // Au retour d'un stand-by, on propose ceux qui n'avaient pas fini
        $saisie = new Planification($ticket->getIntervenants(true) ?: $ticket->getIntervenants());
        $saisie->heures = null === $ticket->getDureeEstimee() ? 2 : $ticket->getDureeEstimee() / 60;
        $saisie->debut = $ticket->getDebutPrevu() ?? $joursOuvres->prochain($clock->now()->modify('+1 day')->setTime(Planning::OUVERTURE, 0));

        // Changement préparé en glissant le ticket sur le planning
        if ($choisis = $request->query->all('equipe')) {
            $saisie->intervenants = new ArrayCollection(array_values(array_filter($intervenants->actifs(), static fn (Intervenant $i) => \in_array((string) $i->getId(), $choisis, true))));
            $saisie->debut = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $request->query->getString('debut')) ?: $saisie->debut;
        }

        $form = $this->createForm(PlanificationType::class, $saisie)->handleRequest($request);
        $passe = $this->tempsDejaPasse($request);

        if ($form->isSubmitted() && null === $passe) {
            $form->addError(new FormError("Le temps déjà passé doit être un nombre d'heures."));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $auteur = (string) $utilisateur->getPrenomNom();

            if ($form->get('creneau')->isClicked()) {
                $actifs = $intervenants->actifs();
                $adaptes = array_filter($actifs, static fn ($intervenant) => $intervenant->sOccupeDe($ticket->getType()));
                $equipes = $saisie->intervenants->isEmpty() ? array_map(static fn ($intervenant) => [$intervenant], array_values($adaptes ?: $actifs)) : [$saisie->intervenants->getValues()];
                $creneau = $planning->premierCreneau($equipes, $saisie->getMinutes(), $ticket);

                if (null === $creneau) {
                    $form->addError(new FormError('Aucun créneau libre dans les trois prochains mois.'));
                } else {
                    // Rien n'est enregistré : le créneau est seulement proposé dans le formulaire
                    $saisie->intervenants = new ArrayCollection($creneau->equipe);
                    $saisie->debut = $creneau->debut;
                    $form = $this->createForm(PlanificationType::class, $saisie);
                    $this->addFlash('info', \sprintf('Créneau proposé : %s, %s à %s. Validez pour le réserver.', $this->prenoms($creneau->equipe), $format->jour($creneau->debut), $format->heure($creneau->debut)));

                    // Turbo n'affiche la réponse d'un envoi de formulaire que si c'est une redirection ou une erreur
                    return $this->render('admin/ticket/voir.html.twig', ['ticket' => $ticket, 'form' => $form->createView()], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
                }
            } elseif ($form->get('estimer')->isClicked()) {
                if ($this->gestion->peut($ticket, 'estimer')) {
                    $this->gestion->estimer($ticket, $saisie->getMinutes(), $auteur);

                    return $this->versTicket($ticket);
                }

                $form->addError(new FormError('Ce ticket est déjà planifié.'));
            } else {
                $debut = $joursOuvres->prochain($saisie->debut);
                $equipe = $saisie->intervenants->getValues();
                $conflits = $absents = [];

                foreach ($equipe as $intervenant) {
                    if (null !== $conflit = $planning->conflit($intervenant, $debut, $saisie->getMinutes(), $ticket)) {
                        $conflits[] = [$intervenant, $conflit];
                    }

                    if (null !== $absence = $planning->absence($intervenant, $debut, $saisie->getMinutes())) {
                        $absents[] = $absence;
                    }
                }

                if (([] === $conflits && [] === $absents) || $saisie->forcer) {
                    $this->gestion->planifier($ticket, $equipe, $debut, $saisie->getMinutes(), $auteur, $passe);
                    $this->addFlash('succes', \sprintf('Attribué à %s, %s à %s.', $this->prenoms($equipe), $format->jour($debut), $format->heure($debut)));

                    return $this->versTicket($ticket);
                }

                foreach ($absents as $absence) {
                    $form->addError(new FormError(\sprintf(
                        "Absence de %s du %s au %s. Changez de date ou de personne, ou cochez « Planifier quand même ».",
                        $absence->getIntervenant()->getPrenom(),
                        $format->jour($absence->getDebut()),
                        $format->jour($absence->getFin()),
                    )));
                }

                foreach ($conflits as [$intervenant, $conflit]) {
                    $form->addError(new FormError(\sprintf(
                        '%s est déjà pris %s de %s à %s (%s). Changez de créneau, ou cochez « Planifier quand même ».',
                        $intervenant->getPrenom(),
                        $format->jour($conflit->segment->debut),
                        $format->heure($conflit->segment->debut),
                        $format->heure($conflit->segment->fin),
                        $conflit->ticket->getBateauNom(),
                    )));
                }
            }
        }

        return $this->render('admin/ticket/voir.html.twig', ['ticket' => $ticket, 'form' => $form]);
    }

    /** Fragment rechargé quand la date ou la durée change. */
    #[Route('/{id}/disponibilites', name: 'disponibilites', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function disponibilites(
        Ticket $ticket,
        IntervenantRepository $intervenants,
        Planning $planning,
        #[MapQueryParameter] string $debut,
        #[MapQueryParameter] float $heures,
    ): Response {
        $debut = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($debut, 0, 16));
        $minutes = (int) round($heures * 60);

        if (false === $debut || $minutes < 1 || $minutes > Planning::DUREE_MAX) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $etats = [];

        foreach ($intervenants->actifs() as $intervenant) {
            $etats[] = ['intervenant' => $intervenant, 'absence' => $planning->absence($intervenant, $debut, $minutes), 'conflit' => $planning->conflit($intervenant, $debut, $minutes, $ticket)];
        }

        return $this->render('admin/ticket/_disponibilites.html.twig', ['ticket' => $ticket, 'etats' => $etats]);
    }

    #[Route('/{id}/attendre-pieces', name: 'attendre_pieces', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function attendrePieces(Ticket $ticket, Request $request, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $pieces = mb_substr(trim($request->getPayload()->getString('pieces')), 0, 255);

        if ('' === $pieces) {
            $this->addFlash('erreur', 'Indiquez les pièces attendues.');

            return $this->versTicket($ticket);
        }

        return $this->siPossible($ticket, 'attendre_pieces', fn () => $this->gestion->attendrePieces($ticket, $pieces, (string) $utilisateur->getPrenomNom()));
    }

    #[Route('/{id}/pieces-arrivees', name: 'recevoir_pieces', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function recevoirPieces(Ticket $ticket, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->siPossible($ticket, 'recevoir_pieces', fn () => $this->gestion->recevoirPieces($ticket, (string) $utilisateur->getPrenomNom()));
    }

    #[Route('/{id}/demarrer', name: 'demarrer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function demarrer(Ticket $ticket, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->siPossible($ticket, 'demarrer', fn () => $this->gestion->demarrer($ticket, (string) $utilisateur->getPrenomNom()));
    }

    #[Route('/{id}/terminer', name: 'terminer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function terminer(Ticket $ticket, Request $request, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $minutes = $this->tempsSaisi($ticket, $request);

        if (null === $minutes) {
            $this->addFlash('erreur', \count($ticket->getAffectations()) > 1 ? 'Indiquez le temps de chaque personne, en heures. Mettez 0 si elle n\'est pas intervenue.' : 'Indiquez le temps passé, en heures.');

            return $this->versTicket($ticket);
        }

        if (Ticket::STATUT_TERMINE === $ticket->getStatut()) {
            $this->gestion->corrigerTemps($ticket, $minutes, (string) $utilisateur->getPrenomNom());

            return $this->versTicket($ticket);
        }

        return $this->siPossible($ticket, 'terminer', fn () => $this->gestion->terminer($ticket, $minutes, (string) $utilisateur->getPrenomNom()));
    }

    #[Route('/{id}/rouvrir', name: 'rouvrir', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function rouvrir(Ticket $ticket, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->siPossible($ticket, 'rouvrir', fn () => $this->gestion->rouvrir($ticket, (string) $utilisateur->getPrenomNom()));
    }

    #[Route('/{id}/noter', name: 'noter', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function noter(Ticket $ticket, Request $request, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $texte = trim($request->getPayload()->getString('texte'));

        if ('' !== $texte) {
            $this->gestion->noter($ticket, $texte, (string) $utilisateur->getPrenomNom());
        }

        return $this->versTicket($ticket);
    }

    /** Relie le ticket à une fiche existante, ou en crée une avec ses informations. */
    #[Route('/{id}/navire', name: 'navire', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function navire(Ticket $ticket, Request $request, NavireRepository $navires, Rapprochements $rapprochements, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $choix = $request->getPayload()->getString('navire');
        $auteur = (string) $utilisateur->getPrenomNom();

        if ($ticket->isSpam()) {
            $this->addFlash('erreur', 'Un spam ne se relie pas à un navire.');
        } elseif ('nouveau' === $choix) {
            $rapprochements->creerNavire($ticket, $auteur);
            $this->addFlash('succes', 'Fiche créée et reliée à ce ticket. Elle reste à vérifier.');
        } elseif (ctype_digit($choix) && $navire = $navires->find((int) $choix)) {
            $rapprochements->relier($ticket, $navire, $auteur);
            $this->addFlash('succes', \sprintf('Ticket relié à %s.', $navire->getNom()));
        } else {
            $this->addFlash('erreur', 'Choisissez un navire.');
        }

        return $this->versTicket($ticket);
    }

    /** Recopie dans les fiches les informations du ticket cochées par l'admin. */
    #[Route('/{id}/fiche', name: 'fiche', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function fiche(Ticket $ticket, Request $request, Rapprochements $rapprochements, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $champs = array_values(array_filter($request->getPayload()->all('champs'), \is_string(...)));
        $changes = $rapprochements->mettreAJour($ticket, $champs, (string) $utilisateur->getPrenomNom());
        $this->addFlash($changes ? 'succes' : 'erreur', $changes ? \sprintf('Fiche mise à jour : %s.', implode(', ', $changes)) : 'Cochez ce que vous voulez reporter dans la fiche.');

        return $this->versTicket($ticket);
    }

    #[Route('/{id}/spam', name: 'spam', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function spam(Ticket $ticket, Request $request, InterventionRepository $interventions, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $spam = $request->getPayload()->getBoolean('spam');

        if (Ticket::STATUT_TERMINE === $ticket->getStatut()) {
            $this->addFlash('erreur', 'Un ticket terminé ne peut pas être un spam.');
        } elseif ($spam && $interventions->count(['ticket' => $ticket])) {
            $this->addFlash('erreur', "Ce ticket a déjà donné une intervention dans l'historique du navire.");
        } elseif ($spam !== $ticket->isSpam()) {
            $this->gestion->marquerSpam($ticket, $spam, (string) $utilisateur->getPrenomNom());
            $this->addFlash('succes', $spam ? 'Ticket rangé dans les spams.' : 'Ticket remis dans la liste.');
        }

        return $this->versTicket($ticket);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Ticket $ticket): Response
    {
        $this->gestion->supprimer($ticket);
        $this->addFlash('succes', 'Ticket supprimé, avec ses photos et ses notes.');

        return $this->redirectToRoute('admin_ticket_liste', [], Response::HTTP_SEE_OTHER);
    }

    private function siPossible(Ticket $ticket, string $transition, callable $action): Response
    {
        if ($this->gestion->peut($ticket, $transition)) {
            $action();
        } else {
            $this->addFlash('erreur', 'Ce ticket a changé entre-temps. Vérifiez son statut.');
        }

        return $this->versTicket($ticket);
    }

    private function versTicket(Ticket $ticket): Response
    {
        return $this->redirectToRoute('admin_ticket_voir', ['id' => $ticket->getId()], Response::HTTP_SEE_OTHER);
    }

    /** @return array<int, int>|null Minutes par identifiant. Null si une saisie ne convient pas */
    private function tempsDejaPasse(Request $request): ?array
    {
        $minutes = [];

        foreach ($request->getPayload()->all('passe') as $id => $heures) {
            if ('' !== $heures) {
                if (!is_numeric($heures) || $heures < 0 || $heures > 1000) {
                    return null;
                }

                $minutes[(int) $id] = (int) round((float) $heures * 60);
            }
        }

        return $minutes;
    }

    /** @return int|array<int, int>|null Minutes, par personne s'il y en a plusieurs. Null si la saisie ne convient pas */
    private function tempsSaisi(Ticket $ticket, Request $request): int|array|null
    {
        $saisie = $request->getPayload();

        if (\count($ticket->getAffectations()) < 2) {
            $minutes = (int) round((float) $saisie->getString('heures') * 60);

            return $minutes < 1 || $minutes > 60000 ? null : $minutes;
        }

        $temps = $saisie->all('temps');
        $minutes = [];

        foreach ($ticket->getIntervenants() as $intervenant) {
            $heures = $temps[$intervenant->getId()] ?? null;

            if (!is_numeric($heures) || $heures < 0 || $heures > 1000) {
                return null;
            }

            $minutes[$intervenant->getId()] = (int) round((float) $heures * 60);
        }

        return array_sum($minutes) < 1 ? null : $minutes;
    }

    /** @param list<Intervenant> $equipe */
    private function prenoms(array $equipe): string
    {
        return Format::liste(array_map(static fn (Intervenant $i) => (string) $i->getPrenom(), $equipe));
    }
}
