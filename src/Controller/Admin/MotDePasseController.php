<?php

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Form\MotDePasseType;
use App\Service\Courriels;
use App\Service\MotsDePasse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Les pages « oublié » et « nouveau » sont sous /admin/connexion : elles s'ouvrent sans être connecté. */
class MotDePasseController extends AbstractController
{
    public function __construct(
        private readonly MotsDePasse $motsDePasse,
        #[Target('mot_de_passe')] private readonly RateLimiterFactoryInterface $limiteur,
    ) {
    }

    #[Route('/admin/mon-compte/mot-de-passe', name: 'admin_compte_mot_de_passe', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function changer(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        $form = $this->createForm(MotDePasseType::class, null, ['actuel' => true]);

        // Compté avant la vérification : une session laissée ouverte ne permet pas de deviner le mot de passe
        if ($request->isMethod('POST') && !$this->accepte('compte-'.$utilisateur->getId())) {
            $form->addError(new FormError("Trop d'essais. Attendez un quart d'heure."));

            return $this->render('admin/mot_de_passe/changer.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        if ($form->handleRequest($request)->isSubmitted() && $form->isValid()) {
            $this->motsDePasse->changer($utilisateur, $form->get('nouveau')->getData());
            $this->addFlash('succes', 'Votre mot de passe est changé. Vos autres appareils devront se reconnecter.');

            return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/mot_de_passe/changer.html.twig', ['form' => $form]);
    }

    #[Route('/admin/mon-compte/essai-email', name: 'admin_compte_essai_email', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    #[IsCsrfTokenValid('submit')]
    public function essaiEmail(Courriels $courriels): Response
    {
        $courriels->essayer()
            ? $this->addFlash('succes', "L'email d'essai est parti. Vérifiez qu'il est bien arrivé dans votre boîte.")
            : $this->addFlash('erreur', "L'email d'essai n'est pas parti. Prévenez la personne qui met le site en ligne.");

        return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/connexion/mot-de-passe-oublie', name: 'mot_de_passe_oublie', methods: ['GET'])]
    public function oublie(Courriels $courriels): Response
    {
        return $this->render('admin/mot_de_passe/oublie.html.twig', ['regle' => $courriels->estRegle(), 'envoye' => false, 'refuse' => false]);
    }

    #[Route('/admin/connexion/mot-de-passe-oublie', name: 'mot_de_passe_demander', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function demander(Request $request, Courriels $courriels, EventDispatcherInterface $evenements): Response
    {
        $email = mb_substr(trim((string) $request->getPayload()->get('email')), 0, 180);
        $accepte = $this->accepte('ip-'.$request->getClientIp()) && $this->accepte('email-'.mb_strtolower($email));

        if ($accepte) {
            // Envoyé après la réponse : ni le texte ni la durée ne disent si le compte existe
            $evenements->addListener(KernelEvents::TERMINATE, fn () => $this->motsDePasse->envoyerLien($email));
        }

        return $this->render(
            'admin/mot_de_passe/oublie.html.twig',
            ['regle' => $courriels->estRegle(), 'envoye' => $accepte, 'refuse' => !$accepte],
            new Response(status: $accepte ? Response::HTTP_OK : Response::HTTP_TOO_MANY_REQUESTS),
        );
    }

    #[Route('/admin/connexion/nouveau-mot-de-passe', name: 'mot_de_passe_nouveau', methods: ['GET', 'POST'])]
    public function nouveau(
        Request $request,
        #[MapQueryParameter] int $compte = 0,
        #[MapQueryParameter] int $expire = 0,
        #[MapQueryParameter] string $cle = '',
    ): Response {
        $utilisateur = $this->motsDePasse->compteDuLien($compte, $expire, $cle);
        $form = $this->createForm(MotDePasseType::class);

        if ($utilisateur && $form->handleRequest($request)->isSubmitted() && $form->isValid()) {
            $this->motsDePasse->changer($utilisateur, $form->get('nouveau')->getData());
            $this->addFlash('succes', 'Votre mot de passe est changé. Connectez-vous avec le nouveau.');

            return $this->redirectToRoute('admin_connexion', [], Response::HTTP_SEE_OTHER);
        }

        $reponse = $this->render('admin/mot_de_passe/nouveau.html.twig', ['form' => $form, 'valable' => null !== $utilisateur]);
        $reponse->headers->set('Referrer-Policy', 'same-origin');
        $reponse->headers->set('Cache-Control', 'private, no-store');

        return $reponse;
    }

    private function accepte(string $cle): bool
    {
        return $this->limiteur->create($cle)->consume()->isAccepted();
    }
}
