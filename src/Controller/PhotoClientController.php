<?php

namespace App\Controller;

use App\Entity\PhotoClient;
use App\Security\AccesAtelierVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Sert les photos des clients à l'équipe seulement. L'atelier ne voit que celles des tickets. */
class PhotoClientController extends AbstractController
{
    #[Route('/photos-clients/{id}', name: 'photo_client', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    // Le témoin de la tablette n'est envoyé que sous /atelier
    #[Route('/atelier/photos/{id}', name: 'photo_client_atelier', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(AccesAtelierVoter::ACCES)]
    public function voir(PhotoClient $photo, #[Autowire('%dossier_photos_clients%')] string $dossier): BinaryFileResponse
    {
        if (null === $photo->getTicket()) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        $chemin = $dossier.'/'.$photo->getFichier();

        if (!is_file($chemin)) {
            throw $this->createNotFoundException();
        }

        return $this->file($chemin, disposition: 'inline');
    }
}
