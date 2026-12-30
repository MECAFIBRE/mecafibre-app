<?php

namespace App\Service;

use App\Entity\Bateau;
use App\Entity\Demande;
use App\Entity\Piece;
use App\Entity\PhotoClient;
use App\Entity\Ticket;
use App\Form\Contact;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Transforme le formulaire public en ticket ou en demande, puis prévient l'atelier et le client. */
class ReceptionDemandes
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GestionTickets $gestion,
        private readonly Galerie $galerie,
        private readonly Courriels $courriels,
        #[Autowire('%dossier_photos_clients%')]
        private readonly string $dossier,
    ) {
    }

    /** @param list<UploadedFile> $photos Images déjà validées. */
    public function recevoir(Contact $contact, array $photos, ?Bateau $bateau, ?Piece $piece): Ticket|Demande
    {
        if (Contact::INTERVENTION === $contact->genre) {
            $recue = (new Ticket())
                ->setBateauNom((string) $contact->bateau)->setPlace((string) $contact->place)->setBateauModele($contact->modele)->setImmatriculation($contact->immatriculation)
                ->setType((string) $contact->type)->setUrgent($contact->urgent)->setClientPresent($contact->present)
                ->setDescription((string) $contact->message)
                ->setPrenom((string) $contact->prenom)->setNom((string) $contact->nom)
                ->setTelephone((string) $contact->telephone)->setEmail($contact->email);
        } else {
            $recue = (new Demande())
                ->setType(match (true) {
                    Contact::DEVIS === $contact->genre => Demande::TYPE_DEVIS,
                    null !== $piece => Demande::TYPE_DISPONIBILITE,
                    default => Demande::TYPE_CONSEIL,
                })
                ->setNom(trim($contact->prenom.' '.$contact->nom))->setEmail((string) $contact->email)->setTelephone((string) $contact->telephone)
                ->setBateauModele($contact->modele)->setMessage((string) $contact->message)
                ->setBateauConcerne($bateau)->setPieceConcernee($piece);
        }

        foreach ($photos as $photo) {
            new PhotoClient($this->galerie->ranger($photo, $this->dossier), $recue);
        }

        if ($recue instanceof Ticket) {
            $this->gestion->creer($recue, 'Site', 'Demande reçue depuis le site');
        } else {
            $this->em->persist($recue);
            $this->em->flush();
        }

        $this->courriels->demandeRecue($recue);

        return $recue;
    }
}
