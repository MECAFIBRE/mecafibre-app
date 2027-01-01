<?php

namespace App\Controller\Admin;

use App\Entity\Intervenant;
use App\Entity\Manutention;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\Format;
use App\Service\GestionTickets;
use App\Service\JoursOuvres;
use App\Service\Manutentions;
use App\Service\Planning;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

class PlanningController extends AbstractController
{
    /** Durée d'un ticket posé sur le planning sans avoir été estimé. */
    private const MINUTES_PAR_DEFAUT = 120;

    #[Route('/admin/planning/mois', name: 'admin_planning_mois', methods: ['GET'])]
    public function mois(Planning $planning, Manutentions $manutentions, JoursOuvres $joursOuvres, ClockInterface $clock, #[MapQueryParameter] string $mois = ''): Response
    {
        $premier = (\DateTimeImmutable::createFromFormat('!Y-m', $mois) ?: $clock->now()->modify('first day of this month'))->setTime(0, 0);
        $suivant = $premier->modify('+1 month');
        // Un mois qui commence un week-end s'affiche à partir du lundi suivant
        $debut = (int) $premier->format('N') > 5 ? $premier->modify('next monday') : $premier->modify('monday this week');
        $blocs = [];

        foreach ($planning->periode($debut, $suivant->modify('+7 days')) as $parJour) {
            foreach ($parJour as $date => $occupations) {
                foreach ($occupations as $occupation) {
                    // Un travail à plusieurs ne s'affiche qu'une fois dans le mois
                    $blocs[$date][$occupation->ticket->getId()] = $occupation;
                }
            }
        }

        $calendrier = $manutentions->calendrier($debut, $suivant->modify('+7 days'));
        $semaines = $absents = [];

        foreach ($planning->absences($debut, $suivant->modify('+7 days')) as $parJour) {
            foreach ($parJour as $date => $absence) {
                if (!$absence->enAttente()) {
                    $absents[$date][] = $absence->getIntervenant()->getPrenom();
                }
            }
        }

        for ($lundi = $debut; $lundi < $suivant; $lundi = $lundi->modify('+7 days')) {
            $jours = [];

            for ($i = 0; $i < 5; ++$i) {
                $date = $lundi->modify("+$i days");
                $duJour = $blocs[$date->format('Y-m-d')] ?? [];
                usort($duJour, static fn ($a, $b) => $a->segment->debut <=> $b->segment->debut);
                $jours[] = ['date' => $date, 'ferie' => $joursOuvres->estFerie($date), 'blocs' => $duJour, 'absents' => $absents[$date->format('Y-m-d')] ?? []] + $calendrier[$date->format('Y-m-d')];
            }

            $semaines[] = $jours;
        }

        return $this->render('admin/planning_mois.html.twig', [
            'mois_affiche' => $premier,
            'aujourdhui' => $clock->now(),
            'semaines' => $semaines,
            'week_end' => array_filter($manutentions->duWeekEnd($calendrier), static fn ($mouvement) => $mouvement->le >= $premier && $mouvement->le < $suivant),
        ]);
    }

    #[Route('/admin/planning', name: 'admin_planning', methods: ['GET'])]
    public function index(
        Planning $planning,
        Manutentions $manutentions,
        IntervenantRepository $intervenants,
        TicketRepository $tickets,
        JoursOuvres $joursOuvres,
        ClockInterface $clock,
        #[MapQueryParameter] string $semaine = '',
    ): Response {
        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $semaine) ?: $clock->now();
        $lundi = $jour->modify('monday this week')->setTime(0, 0);
        $grille = $planning->semaine($lundi);
        $calendrier = $manutentions->calendrier($lundi, $lundi->modify('+7 days'));
        $jours = [];

        for ($i = 0; $i < 5; ++$i) {
            $date = $lundi->modify("+$i days");
            $jours[] = ['date' => $date, 'ferie' => $joursOuvres->estFerie($date)];
        }

        return $this->render('admin/planning.html.twig', [
            'lundi' => $lundi,
            'aujourdhui' => $clock->now()->format('Y-m-d'),
            'jours' => $jours,
            'grille' => $grille,
            'manutentions' => $calendrier,
            'week_end' => $manutentions->duWeekEnd($calendrier),
            'absences' => $planning->absences($lundi, $lundi->modify('+7 days')),
            // Un ancien membre de l'équipe reste visible les semaines où il a travaillé
            'intervenants' => array_filter($intervenants->findBy([], ['prenom' => 'ASC']), static fn ($i) => $i->isActif() || isset($grille[$i->getId()])),
            'a_planifier' => $tickets->parStatuts([Ticket::STATUT_NOUVEAU, Ticket::STATUT_ESTIME]),
        ]);
    }

    /**
     * Ticket glissé sur un autre jour, ou sur une autre personne. L'heure est gardée si elle est libre.
     * « de » est la personne sur qui le ticket a été pris, « vers » celle sur qui il est posé.
     */
    #[Route('/admin/planning/deplacer/{id}', name: 'admin_planning_deplacer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function deplacer(
        Ticket $ticket,
        Request $request,
        Planning $planning,
        GestionTickets $gestion,
        IntervenantRepository $intervenants,
        JoursOuvres $joursOuvres,
        Format $format,
        #[CurrentUser] Utilisateur $utilisateur,
    ): Response {
        $saisie = $request->getPayload();
        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie->getString('jour'));
        $retour = $this->retour($request);

        if (!$jour || !$gestion->peut($ticket, 'planifier')) {
            $this->addFlash('erreur', 'Ce ticket ne peut pas être déplacé. Ouvrez-le pour vérifier son statut.');

            return $retour;
        }

        if (!$joursOuvres->estOuvre($jour)) {
            $this->addFlash('erreur', \sprintf('Le %s est férié.', $format->jour($jour)));

            return $retour;
        }

        $avant = $ticket->getIntervenants(true);
        $equipe = $avant;
        $vers = $saisie->getString('vers');

        if ('' !== $vers && $vers !== $saisie->getString('de')) {
            $personne = $intervenants->findOneBy(['id' => $vers, 'actif' => true]);

            if (null === $personne) {
                $this->addFlash('erreur', "Cette personne ne fait plus partie de l'équipe.");

                return $retour;
            }

            // Posé sur un collègue déjà prévu, le ticket garde toute son équipe et ne change que de jour
            if (!\in_array($personne, $avant, true)) {
                $equipe = array_values(array_filter($avant, static fn (Intervenant $i) => (string) $i->getId() !== $saisie->getString('de')));
                $equipe[] = $personne;
            }
        }

        if ([] === $equipe) {
            $this->addFlash('erreur', "Ouvrez ce ticket pour choisir d'abord qui intervient.");

            return $retour;
        }

        $minutes = $ticket->getDureeEstimee() ?? self::MINUTES_PAR_DEFAUT;
        $debut = $planning->debutLibre($equipe, $jour, $minutes, $ticket->getDebutPrevu(), $ticket);
        $prenoms = Format::liste(array_map(static fn (Intervenant $i) => (string) $i->getPrenom(), $equipe));

        if (null === $debut) {
            $this->addFlash('erreur', \sprintf("%s n'a pas été déplacé : pas assez de temps libre pour %s à partir du %s (%s). Pour le placer quand même, ouvrez le ticket.", $ticket->getBateauNom(), $prenoms, $format->jour($jour), $format->duree($minutes)));

            return $retour;
        }

        $retires = array_filter($avant, static fn (Intervenant $i) => !\in_array($i, $equipe, true));

        if ($retires && \in_array($ticket->getStatut(), [Ticket::STATUT_EN_COURS, Ticket::STATUT_STANDBY], true)) {
            $this->addFlash('info', \sprintf("Ce ticket a déjà commencé. Indiquez le temps passé par %s, puis validez : rien n'est encore changé.", Format::liste(array_map(static fn (Intervenant $i) => (string) $i->getPrenom(), $retires))));

            return $this->redirectToRoute('admin_ticket_voir', [
                'id' => $ticket->getId(),
                'equipe' => array_map(static fn (Intervenant $i) => $i->getId(), $equipe),
                'debut' => $debut->format('Y-m-d\TH:i'),
            ], Response::HTTP_SEE_OTHER);
        }

        $sansDuree = null === $ticket->getDureeEstimee();
        $gestion->planifier($ticket, $equipe, $debut, $minutes, (string) $utilisateur->getPrenomNom());
        $this->addFlash('succes', \sprintf('%s : %s, %s à %s%s.', $ticket->getBateauNom(), $prenoms, $format->jour($debut), $format->heure($debut), $sansDuree ? \sprintf(', %s par défaut. Ouvrez le ticket pour changer la durée', $format->duree($minutes)) : ''));

        return $retour;
    }

    /** Mise à terre ou mise à flot glissée sur un autre jour. L'heure ne change pas. */
    #[Route('/admin/planning/manutentions/{id}/{mouvement}', name: 'admin_planning_deplacer_manutention', requirements: ['id' => Requirement::DIGITS, 'mouvement' => 'terre|flot'], methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function deplacerManutention(Manutention $manutention, string $mouvement, Request $request, EntityManagerInterface $em, Format $format): Response
    {
        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->getPayload()->getString('jour'));
        $avant = $manutention->getDate($mouvement);

        if (!$jour || null === $avant) {
            $this->addFlash('erreur', 'Cette manutention a changé entre-temps. Vérifiez ses dates.');

            return $this->retour($request);
        }

        $le = $jour->setTime((int) $avant->format('G'), (int) $avant->format('i'));

        if (!$manutention->setDate($mouvement, $le)->datesEnOrdre()) {
            $this->addFlash('erreur', \sprintf("%s n'a pas été déplacé : la mise à flot doit être après la mise à terre.", $manutention->getBateau()));

            return $this->retour($request);
        }

        $em->flush();
        $this->addFlash('succes', \sprintf('%s de %s : %s à %s.', Manutention::MOUVEMENTS[$mouvement], $manutention->getBateau(), $format->jour($le), $format->heure($le)));

        return $this->retour($request);
    }

    /** La semaine ou le mois que l'on regardait. */
    private function retour(Request $request): Response
    {
        $saisie = $request->getPayload();
        $mois = $saisie->getString('mois');

        return '' === $mois
            ? $this->redirectToRoute('admin_planning', ['semaine' => $saisie->getString('semaine')], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('admin_planning_mois', ['mois' => $mois], Response::HTTP_SEE_OTHER);
    }
}
