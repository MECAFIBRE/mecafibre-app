<?php

namespace App\Service;

use App\Entity\EvenementTicket;
use App\Entity\Intervenant;
use App\Entity\NoteTicket;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/** Fait avancer un ticket et garde la trace de qui a fait quoi. */
class GestionTickets
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Target('ticket')]
        private readonly WorkflowInterface $workflow,
        private readonly Format $format,
        private readonly ClockInterface $clock,
    ) {
    }

    public function peut(Ticket $ticket, string $transition): bool
    {
        return $this->workflow->can($ticket, $transition);
    }

    public function creer(Ticket $ticket, string $auteur, string $libelle = 'Ticket créé'): void
    {
        $this->em->persist($ticket);
        $this->tracer($ticket, $libelle, $auteur);
    }

    public function estimer(Ticket $ticket, int $minutes, string $auteur): void
    {
        $this->workflow->apply($ticket, 'estimer');
        $ticket->setDureeEstimee($minutes);
        $this->tracer($ticket, \sprintf('Temps estimé : %s', $this->format->duree($minutes)), $auteur);
    }

    public function planifier(Ticket $ticket, Intervenant $intervenant, \DateTimeImmutable $debut, int $minutes, string $auteur): void
    {
        $this->workflow->apply($ticket, 'planifier');
        $ticket->setIntervenant($intervenant)->setDebutPrevu($debut)->setDureeEstimee($minutes)->setMotifStandby(null);
        $this->tracer($ticket, \sprintf('Attribué à %s, %s à %s (%s)', $intervenant->getPrenom(), $this->format->jour($debut), $this->format->heure($debut), $this->format->duree($minutes)), $auteur);
    }

    public function demarrer(Ticket $ticket, string $auteur): void
    {
        $reprise = Ticket::STATUT_STANDBY === $ticket->getStatut();
        $this->workflow->apply($ticket, 'demarrer');
        $ticket->setMotifStandby(null);
        $this->tracer($ticket, $reprise ? 'Intervention reprise' : 'Intervention démarrée', $auteur);
    }

    public function bloquer(Ticket $ticket, string $motif, string $auteur): void
    {
        $this->workflow->apply($ticket, 'bloquer');
        $ticket->setMotifStandby($motif);
        $this->tracer($ticket, \sprintf('Mis en stand-by : %s', mb_lcfirst($ticket->getMotifStandbyLibelle())), $auteur);
    }

    public function terminer(Ticket $ticket, int $minutes, string $auteur): void
    {
        $this->workflow->apply($ticket, 'terminer');
        $ticket->setDureeReelle($minutes)->setMotifStandby(null)->setTermineLe($this->clock->now());
        $this->tracer($ticket, \sprintf('Terminé, temps passé : %s', $this->format->duree($minutes)), $auteur);
    }

    public function rouvrir(Ticket $ticket, string $auteur): void
    {
        $this->workflow->apply($ticket, 'rouvrir');
        $ticket->setDureeReelle(null)->setTermineLe(null);
        $this->tracer($ticket, 'Ticket rouvert', $auteur);
    }

    public function corrigerTemps(Ticket $ticket, int $minutes, string $auteur): void
    {
        $ticket->setDureeReelle($minutes);
        $this->tracer($ticket, \sprintf('Temps passé corrigé : %s', $this->format->duree($minutes)), $auteur);
    }

    public function noter(Ticket $ticket, string $texte, string $auteur): void
    {
        $ticket->getNotes()->add(new NoteTicket($ticket, $texte, $auteur, $this->clock->now()));
        $this->em->flush();
    }

    private function tracer(Ticket $ticket, string $libelle, string $auteur): void
    {
        $ticket->getEvenements()->add(new EvenementTicket($ticket, $libelle, $auteur, $this->clock->now()));
        $this->em->flush();
    }
}
