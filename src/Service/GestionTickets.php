<?php

namespace App\Service;

use App\Entity\EvenementTicket;
use App\Entity\Intervenant;
use App\Entity\Intervention;
use App\Entity\Navire;
use App\Entity\NoteTicket;
use App\Entity\Proprietaire;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
        private readonly Rapprochements $rapprochements,
        private readonly LoggerInterface $logger,
        private readonly Galerie $galerie,
        #[Autowire('%dossier_photos_clients%')]
        private readonly string $dossierPhotos,
    ) {
    }

    public function peut(Ticket $ticket, string $transition): bool
    {
        return !$ticket->isSpam() && $this->workflow->can($ticket, $transition);
    }

    /** Reprend les fiches du client et du navire choisis. Sans client choisi, celui d'une demande reste, sinon c'est le propriétaire. */
    public function preremplir(Ticket $ticket, ?Navire $navire, ?Proprietaire $client = null): void
    {
        if (null !== $navire) {
            $ticket->setNavire($navire)->setBateauNom((string) $navire->getNom())->setImmatriculation($navire->getImmatriculation())
                ->setPlace($navire->getPonton().$navire->getPlace())
                ->setBateauModele(trim($navire->getConstructeur().' '.$navire->getModele()) ?: $ticket->getBateauModele());

            if ('' === $ticket->getClient()) {
                $client ??= $navire->getProprietaires()[0] ?? null;
            }
        }

        if (null === $client) {
            return;
        }

        // Un seul mot est un nom de société ou de famille
        $mots = explode(' ', trim((string) $client->getNom()), 2);
        $ticket->setPrenom(isset($mots[1]) ? $mots[0] : '')->setNom(trim($mots[1] ?? $mots[0]))
            ->setTelephone((string) $client->getTelephone())->setEmail($client->getEmail());
    }

    /** @param Proprietaire|null $client Client choisi par l'admin : un navire créé avec le ticket lui appartiendra */
    public function creer(Ticket $ticket, string $auteur, string $libelle = 'Ticket créé', ?Proprietaire $client = null): void
    {
        $this->em->persist($ticket);
        $this->tracer($ticket, $libelle, $auteur);

        try {
            $this->rapprochements->rapprocher($ticket, $client);
        } catch (\Throwable $erreur) {
            // Le ticket est déjà enregistré : le navire se relie alors à la main
            $this->logger->error("Le navire du ticket n'a pas pu être cherché.", ['exception' => $erreur, 'ticket' => $ticket->getId()]);
        }
    }

    public function marquerSpam(Ticket $ticket, bool $spam, string $auteur): void
    {
        $ticket->setSpam($spam);
        $this->tracer($ticket, $spam ? 'Marqué comme spam' : "N'est plus un spam", $auteur);

        if ($spam) {
            $this->rapprochements->delier($ticket);
        } else {
            $this->rapprochements->rapprocher($ticket);
        }
    }

    public function supprimer(Ticket $ticket): void
    {
        $photos = $ticket->getPhotos()->map(static fn ($photo) => $photo->getFichier())->toArray();
        $navire = $ticket->getNavire();
        // L'intervention validée appartient à l'historique du navire : elle reste
        $this->em->getRepository(Intervention::class)->findOneBy(['ticket' => $ticket])?->detacherDuTicket();
        $this->em->remove($ticket);
        $this->em->flush();
        $this->galerie->supprimer($this->dossierPhotos, $photos);
        $this->rapprochements->nettoyer($navire);
    }

    public function estimer(Ticket $ticket, int $minutes, string $auteur): void
    {
        $this->workflow->apply($ticket, 'estimer');
        $ticket->setDureeEstimee($minutes);
        $this->tracer($ticket, \sprintf('Temps estimé : %s', $this->format->duree($minutes)), $auteur);
    }

    /** Met le ticket de côté : il quitte le planning et la tablette. Un travail commencé garde son équipe, pour ne pas perdre le temps passé. */
    public function attendrePieces(Ticket $ticket, string $pieces, string $auteur): void
    {
        if (Ticket::STATUT_PLANIFIE === $ticket->getStatut()) {
            $ticket->attribuerA([], $this->clock->now());
        }

        $this->workflow->apply($ticket, 'attendre_pieces');
        $ticket->setDebutPrevu(null)->setMotifStandby(null)->setPiecesAttendues($pieces);
        $this->tracer($ticket, \sprintf('En attente de pièces : %s', $pieces), $auteur);
    }

    public function recevoirPieces(Ticket $ticket, string $auteur): void
    {
        $this->workflow->apply($ticket, 'recevoir_pieces');
        $pieces = $ticket->getPiecesAttendues();
        $ticket->setPiecesAttendues(null);
        $this->tracer($ticket, \sprintf('Pièces arrivées : %s', $pieces), $auteur);
    }

    /**
     * @param Intervenant|list<Intervenant> $equipe
     * @param array<int, int>               $passe  Minutes déjà passées par les personnes retirées, rangées par identifiant
     */
    public function planifier(Ticket $ticket, Intervenant|array $equipe, \DateTimeImmutable $debut, int $minutes, string $auteur, array $passe = []): void
    {
        $this->workflow->apply($ticket, 'planifier');
        $equipe = \is_array($equipe) ? $equipe : [$equipe];
        $detail = '';

        foreach ($ticket->getIntervenants(true) as $intervenant) {
            $temps = $passe[$intervenant->getId()] ?? 0;

            if ($temps > 0 && !\in_array($intervenant, $equipe, true)) {
                $ticket->affectationDe($intervenant)->finir($temps, $this->clock->now());
                $detail .= \sprintf('. %s y a passé %s', $intervenant->getPrenom(), $this->format->duree($temps));
            }
        }

        $ticket->attribuerA($equipe, $this->clock->now())->setDebutPrevu($debut)->setDureeEstimee($minutes)->setMotifStandby(null);
        $this->tracer($ticket, \sprintf('Attribué à %s, %s à %s (%s)%s', $ticket->getEquipe(true), $this->format->jour($debut), $this->format->heure($debut), $this->format->duree($minutes), $detail), $auteur);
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

    /** Une personne a fini sa part. Le ticket se termine avec la dernière. */
    public function finir(Ticket $ticket, Intervenant $intervenant, int $minutes, string $auteur): void
    {
        $ticket->affectationDe($intervenant)->finir($minutes, $this->clock->now());

        if ([] === $ticket->getIntervenants(true)) {
            $temps = [];

            foreach ($ticket->getAffectations() as $affectation) {
                $temps[$affectation->getIntervenant()->getId()] = (int) $affectation->getMinutes();
            }

            $this->terminer($ticket, $temps, $auteur);

            return;
        }

        if (Ticket::STATUT_PLANIFIE === $ticket->getStatut()) {
            $this->demarrer($ticket, $auteur);
        }

        $this->tracer($ticket, \sprintf('%s a fini sa part : %s', $intervenant->getPrenom(), $this->format->duree($minutes)), $auteur);
    }

    /** Une personne qui avait fini reprend, seule. */
    public function reprendre(Ticket $ticket, Intervenant $intervenant, string $auteur): void
    {
        $affectation = $ticket->affectationDe($intervenant);

        if (Ticket::STATUT_TERMINE === $ticket->getStatut()) {
            $this->workflow->apply($ticket, 'rouvrir');
            $ticket->setDureeReelle(null)->setTermineLe(null)->setSansIntervention(false);
        }

        $affectation->reprendre();
        $this->tracer($ticket, \sprintf("%s n'a pas fini", $intervenant->getPrenom()), $auteur);
    }

    /** @param int|array<int, int> $minutes Temps de la seule personne, ou temps de chacune rangé par identifiant */
    public function terminer(Ticket $ticket, int|array $minutes, string $auteur): void
    {
        $this->workflow->apply($ticket, 'terminer');
        $temps = $this->enregistrerTemps($ticket, $minutes);
        $ticket->setMotifStandby(null)->setTermineLe($this->clock->now());
        $this->tracer($ticket, \sprintf('Terminé, temps passé : %s', $temps), $auteur);
    }

    public function rouvrir(Ticket $ticket, string $auteur): void
    {
        $this->workflow->apply($ticket, 'rouvrir');
        $ticket->setDureeReelle(null)->setTermineLe(null)->setSansIntervention(false);

        foreach ($ticket->getAffectations() as $affectation) {
            $affectation->reprendre();
        }

        $this->tracer($ticket, 'Ticket rouvert', $auteur);
    }

    /** @param int|array<int, int> $minutes Voir terminer() */
    public function corrigerTemps(Ticket $ticket, int|array $minutes, string $auteur): void
    {
        $this->tracer($ticket, \sprintf('Temps passé corrigé : %s', $this->enregistrerTemps($ticket, $minutes)), $auteur);
    }

    /**
     * @param int|array<int, int> $minutes
     *
     * @return string « 6 h (Mikel 3 h, Nora 3 h) »
     */
    private function enregistrerTemps(Ticket $ticket, int|array $minutes): string
    {
        $affectations = $ticket->getAffectations();
        $plusieurs = \count($affectations) > 1;

        if ($plusieurs && \is_int($minutes)) {
            throw new \LogicException('Il faut le temps de chaque personne.');
        }

        $detail = [];

        foreach ($affectations as $affectation) {
            $intervenant = $affectation->getIntervenant();
            $affectation->finir(\is_int($minutes) ? $minutes : $minutes[$intervenant->getId()], $this->clock->now());
            $detail[] = $intervenant->getPrenom().' '.$this->format->duree($affectation->getMinutes());
        }

        $total = \is_int($minutes) ? $minutes : array_sum($minutes);
        $ticket->setDureeReelle($total);

        return $this->format->duree($total).($plusieurs ? ' ('.implode(', ', $detail).')' : '');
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
