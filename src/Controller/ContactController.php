<?php

namespace App\Controller;

use App\Entity\Bateau;
use App\Entity\Ticket;
use App\Form\Contact;
use App\Form\ContactType;
use App\Repository\BateauRepository;
use App\Repository\PieceRepository;
use App\Service\Courriels;
use App\Service\ReceptionDemandes;
use App\Site\Activites;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class ContactController extends AbstractController
{
    /** « bateau », « piece » et « activite » préremplissent le formulaire depuis une fiche. */
    #[Route('/contact', name: 'contact', methods: ['GET', 'POST'])]
    public function contact(
        Request $request,
        BateauRepository $bateaux,
        PieceRepository $pieces,
        ReceptionDemandes $reception,
        Courriels $courriels,
        #[Target('contact')] RateLimiterFactoryInterface $limiteur,
        #[MapQueryParameter] string $genre = Contact::INTERVENTION,
        #[MapQueryParameter] string $bateau = '',
        #[MapQueryParameter] string $piece = '',
        #[MapQueryParameter] string $activite = '',
    ): Response {
        $bateauConcerne = '' === $bateau ? null : $bateaux->findOneBy(['slug' => $bateau, 'publie' => true]);
        $pieceConcernee = '' === $piece ? null : $pieces->findOneBy(['slug' => $piece, 'publie' => true]);
        $contact = new Contact();
        $contact->genre = isset(Contact::GENRES[$genre]) ? $genre : Contact::INTERVENTION;
        $contact->type = Activites::TOUTES[$activite]['type'] ?? 'autre';
        $contact->message = match (true) {
            null !== $bateauConcerne => $this->messageVisite($bateauConcerne),
            null !== $pieceConcernee => \sprintf("Je cherche cette pièce : %s%s.\nMon moteur : ", $pieceConcernee->getNom(), $pieceConcernee->getReference() ? ' ('.$pieceConcernee->getReference().')' : ''),
            isset(Activites::TOUTES[$activite]) && Contact::INTERVENTION !== $contact->genre => \sprintf('Ma demande concerne : %s. ', Activites::TOUTES[$activite]['titre']),
            default => null,
        };

        $form = $this->createForm(ContactType::class, $contact)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Un robot reçoit la même réponse qu'un visiteur, mais rien n'est enregistré
            if ('' !== (string) $form->get('siteWeb')->getData()) {
                return $this->redirectToRoute('contact_merci', [], Response::HTTP_SEE_OTHER);
            }

            if ($limiteur->create($request->getClientIp())->consume()->isAccepted()) {
                $recue = $reception->recevoir($contact, array_values($form->get('photos')->getData() ?? []), $bateauConcerne, $pieceConcernee);

                // En local aucun email ne part : le message s'affiche quand même, pour pouvoir le relire
                if ($courriels->demandeRecue($recue) || 'dev' === $this->getParameter('kernel.environment')) {
                    $this->addFlash('confirmation', (string) $recue->getEmail());
                }

                return $recue instanceof Ticket
                    ? $this->redirectToRoute('suivi', ['jeton' => $recue->getJeton()], Response::HTTP_SEE_OTHER)
                    : $this->redirectToRoute('contact_merci', [], Response::HTTP_SEE_OTHER);
            }

            $form->addError(new FormError("Vous avez déjà envoyé plusieurs demandes. Attendez un quart d'heure, ou appelez l'atelier au 06 72 85 83 60."));
        }

        return $this->render('site/contact.html.twig', ['form' => $form, 'bateau' => $bateauConcerne, 'piece' => $pieceConcernee]);
    }

    #[Route('/contact/merci', name: 'contact_merci', methods: ['GET'])]
    public function merci(): Response
    {
        return $this->render('site/merci.html.twig');
    }

    /** Page privée du client : l'adresse contient une clé secrète et ne montre ni notes, ni motif de blocage. */
    #[Route('/suivi/{jeton}', name: 'suivi', requirements: ['jeton' => '[0-9a-f]{32}'], methods: ['GET'])]
    public function suivi(#[MapEntity(mapping: ['jeton' => 'jeton'])] Ticket $ticket): Response
    {
        $reponse = $this->render('site/suivi.html.twig', ['ticket' => $ticket]);
        $reponse->headers->set('Referrer-Policy', 'no-referrer');
        $reponse->headers->set('Cache-Control', 'private, no-store');

        return $reponse;
    }

    private function messageVisite(Bateau $bateau): string
    {
        return \sprintf('Je voudrais visiter ce bateau : %s%s. ', $bateau->getNom(), $bateau->getAnnee() ? ' ('.$bateau->getAnnee().')' : '');
    }
}
