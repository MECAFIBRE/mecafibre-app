<?php

namespace App\Service;

use App\Entity\Intervenant;
use App\Entity\Intervention;
use App\Entity\PhotoIntervention;
use App\Entity\Ticket;
use App\Entity\VersionIntervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les interventions et garde la version d'avant à chaque correction. */
class Interventions
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GestionTickets $tickets,
        private readonly Galerie $galerie,
        private readonly Format $format,
        private readonly ClockInterface $clock,
        #[Autowire('%dossier_photos_navires%')]
        private readonly string $dossier,
    ) {
    }

    /** Intervention préremplie avec un ticket terminé. Rien n'est enregistré. */
    public function preparer(Ticket $ticket): Intervention
    {
        $intervention = (new Intervention($ticket->getNavire(), $ticket))
            ->setJour($ticket->getTermineLe()?->setTime(0, 0))
            ->setType($ticket->getType())
            ->setDescription($ticket->getDescription());

        foreach ($ticket->getIntervenants() as $intervenant) {
            $intervention->addIntervenant($intervenant);
        }

        return $intervention;
    }

    /** @param array<string, string> $avant Résultat de contenu() avant la correction, vide pour une création */
    public function enregistrer(Intervention $intervention, ?int $minutes, string $auteur, array $avant = []): void
    {
        $ticket = $intervention->getTicket();

        // Le temps d'un ticket n'existe qu'à un endroit : il est corrigé là-bas
        if (null === $ticket) {
            $intervention->setMinutes($minutes);
        } elseif (null !== $minutes && $minutes !== $ticket->getDureeReelle()) {
            $this->tickets->corrigerTemps($ticket, $minutes, $auteur);
        }

        if ([] === $avant) {
            $this->em->persist($intervention->signer($auteur, $this->clock->now()));
        } elseif ($avant !== $this->contenu($intervention)) {
            $this->archiver($intervention, $avant, $auteur);
        }

        $this->em->flush();
    }

    /** @return array<string, string> Ce que montre l'intervention, champ par champ */
    public function contenu(Intervention $intervention): array
    {
        $photos = $intervention->getPhotos();
        $avant = $photos->filter(static fn (PhotoIntervention $p) => 'avant' === $p->getMoment())->count();

        return array_filter([
            'Date' => $intervention->getJour()?->format('d/m/Y') ?? '',
            'Type' => $intervention->getTypeLibelle(),
            'Travail fait' => (string) $intervention->getDescription(),
            'Fait par' => implode(', ', $intervention->getIntervenants()->map(static fn (Intervenant $i) => $i->getPrenom())->toArray()),
            'Temps passé' => $this->format->duree($intervention->getMinutes()),
            'Heures moteur' => (string) $intervention->getHeuresMoteur(),
            'Pièces utilisées' => (string) $intervention->getPieces(),
            'Travaux à prévoir' => (string) $intervention->getAPrevoir(),
            'Devis ou facture' => (string) $intervention->getReference(),
            'Photos' => $photos->isEmpty() ? '' : \sprintf('%d avant, %d après', $avant, \count($photos) - $avant),
        ], static fn (string $valeur) => '' !== $valeur);
    }

    public function supprimer(Intervention $intervention): void
    {
        $noms = $intervention->getPhotos()->map(static fn (PhotoIntervention $photo) => $photo->getFichier())->toArray();
        $this->em->remove($intervention);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, $noms);
    }

    /** @param iterable<UploadedFile> $envois Images déjà validées */
    public function ajouterPhotos(Intervention $intervention, iterable $envois, string $moment): void
    {
        foreach ($envois as $envoi) {
            $intervention->getPhotos()->add(new PhotoIntervention($intervention, $this->galerie->ranger($envoi, $this->dossier), $moment));
        }

        $this->em->flush();
    }

    public function supprimerPhoto(PhotoIntervention $photo, string $auteur): void
    {
        $intervention = $photo->getIntervention();
        $avant = $this->contenu($intervention);
        $intervention->getPhotos()->removeElement($photo);
        $this->archiver($intervention, $avant, $auteur);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, [$photo->getFichier()]);
    }

    public function cheminPhoto(PhotoIntervention $photo): string
    {
        return $this->dossier.'/'.$photo->getFichier();
    }

    /** @param array<string, string> $avant */
    private function archiver(Intervention $intervention, array $avant, string $auteur): void
    {
        $intervention->getVersions()->add(new VersionIntervention($intervention, $avant));
        $intervention->signer($auteur, $this->clock->now());
    }
}
