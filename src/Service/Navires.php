<?php

namespace App\Service;

use App\Entity\Intervention;
use App\Entity\Manutention;
use App\Entity\Navire;
use App\Entity\PhotoIntervention;
use App\Entity\PhotoNavire;
use App\Entity\Proprietaire;
use App\Entity\ProprieteNavire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Enregistre les navires et garde les fichiers photo en accord avec la base. */
class Navires
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Galerie $galerie,
        private readonly ClockInterface $clock,
        #[Autowire('%dossier_photos_navires%')]
        private readonly string $dossier,
    ) {
    }

    public function creer(Navire $navire, Proprietaire $proprietaire, string $auteur): void
    {
        $navire->setCreePar($auteur);
        $this->em->persist($navire);
        $this->rattacher($navire, $proprietaire);
    }

    public function rattacher(Navire $navire, Proprietaire $proprietaire): void
    {
        $this->em->persist($proprietaire);
        $navire->ajouterProprietaire($proprietaire);
        $this->em->flush();
    }

    /** @param iterable<ProprieteNavire> $partants Ils restent visibles comme anciens propriétaires */
    public function changerProprietaire(Navire $navire, iterable $partants, Proprietaire $nouveau, \DateTimeImmutable $le): void
    {
        foreach ($partants as $propriete) {
            $propriete->terminer($le);
        }

        $this->em->persist($nouveau);
        $navire->ajouterProprietaire($nouveau, $le);
        $this->em->flush();
    }

    /** Le propriétaire reste visible comme ancien propriétaire, ou disparaît du navire s'il y était par erreur ($le vide). */
    public function detacher(ProprieteNavire $propriete, ?\DateTimeImmutable $le): void
    {
        if (null === $le) {
            $propriete->getProprietaire()->getProprietes()->removeElement($propriete);
            $propriete->getNavire()->getProprietes()->removeElement($propriete);
        } else {
            $propriete->terminer($le);
        }

        $this->em->flush();
    }

    /**
     * Ce qui empêche de terminer ces propriétés à cette date, ou null.
     *
     * @param iterable<ProprieteNavire> $proprietes
     */
    public function dateRefusee(iterable $proprietes, ?\DateTimeImmutable $le): ?string
    {
        if (null === $le) {
            return 'Indiquez la date du changement.';
        }

        if ($le > $this->clock->now()) {
            return 'Cette date est dans le futur.';
        }

        foreach ($proprietes as $propriete) {
            if (null !== $propriete->getDepuis() && $propriete->getDepuis() > $le) {
                return "Cette date est avant l'arrivée du propriétaire actuel.";
            }
        }

        return null;
    }

    public function supprimer(Navire $navire): void
    {
        $noms = $navire->getPhotos()->map(static fn (PhotoNavire $photo) => $photo->getFichier())->toArray();

        // SQLite n'applique pas les clés étrangères ici : ce qui dépend du navire est traité à la main
        foreach ($this->em->getRepository(Intervention::class)->findBy(['navire' => $navire]) as $intervention) {
            array_push($noms, ...$intervention->getPhotos()->map(static fn (PhotoIntervention $photo) => $photo->getFichier())->toArray());
            $this->em->remove($intervention);
        }

        foreach ($this->em->getRepository(RappelEntretien::class)->findBy(['navire' => $navire]) as $rappel) {
            $this->em->remove($rappel);
        }

        foreach ($this->em->getRepository(Ticket::class)->findBy(['navire' => $navire]) as $ticket) {
            $ticket->setNavire(null);
        }

        foreach ($this->em->getRepository(Manutention::class)->findBy(['navire' => $navire]) as $manutention) {
            $manutention->setBateauNom($navire->getNom())->setNavire(null);
        }

        $this->em->remove($navire);
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, $noms);
    }

    /** @param iterable<UploadedFile> $envois Images déjà validées. */
    public function ajouterPhotos(Navire $navire, iterable $envois): void
    {
        $position = \count($navire->getPhotos());

        foreach ($envois as $envoi) {
            $navire->getPhotos()->add(new PhotoNavire($navire, $this->galerie->ranger($envoi, $this->dossier), $position++));
        }

        $this->em->flush();
    }

    public function placerPhoto(PhotoNavire $photo, int $rang): void
    {
        $this->galerie->placer($photo->getNavire()->getPhotos(), $photo, $rang);
        $this->em->flush();
    }

    public function supprimerPhoto(PhotoNavire $photo): void
    {
        $navire = $photo->getNavire();
        $navire->getPhotos()->removeElement($photo);
        $this->galerie->numeroter($navire->getPhotos());
        $this->em->flush();
        $this->galerie->supprimer($this->dossier, [$photo->getFichier()]);
    }

    public function cheminPhoto(PhotoNavire $photo): string
    {
        return $this->dossier.'/'.$photo->getFichier();
    }
}
