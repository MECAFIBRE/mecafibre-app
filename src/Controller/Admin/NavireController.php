<?php

namespace App\Controller\Admin;

use App\Entity\Navire;
use App\Entity\PhotoNavire;
use App\Entity\ProprieteNavire;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Form\ChangementProprietaireType;
use App\Form\ChoixProprietaireType;
use App\Form\NavireType;
use App\Repository\InterventionRepository;
use App\Repository\ManutentionRepository;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use App\Repository\RappelEntretienRepository;
use App\Repository\TicketRepository;
use App\Service\ExportNavires;
use App\Service\Fusions;
use App\Service\Galerie;
use App\Service\Historique;
use App\Service\Navires;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/navires', name: 'admin_navire_', requirements: ['id' => Requirement::DIGITS, 'photo' => Requirement::DIGITS, 'propriete' => Requirement::DIGITS])]
class NavireController extends AbstractController
{
    public function __construct(
        private readonly Navires $gestion,
        private readonly NavireRepository $navires,
        private readonly ProprietaireRepository $proprietaires,
    ) {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(TicketRepository $tickets, RappelEntretienRepository $rappels, #[MapQueryParameter] string $q = '', #[MapQueryParameter] string $situation = '', #[MapQueryParameter] string $filtre = '', #[MapQueryParameter] int $page = 1): Response
    {
        $resultat = $this->navires->rechercher($q, $situation, $filtre, $page);

        return $this->render('admin/navire/liste.html.twig', $resultat + [
            'q' => $q,
            'a_verifier' => $this->navires->findBy(['aVerifier' => true], ['creeLe' => 'DESC']),
            'anciens' => $tickets->nombreSansNavire(),
            'a_valider' => $tickets->interventionsAValider(),
            'a_choisir' => $tickets->findBy(['navireAChoisir' => true, 'spam' => false], ['recuLe' => 'DESC']),
            'rappels' => $rappels->dus(),
            'situation' => $situation,
            'filtre' => $filtre,
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / NavireRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    public function export(ExportNavires $export, ClockInterface $clock, #[MapQueryParameter] string $q = '', #[MapQueryParameter] string $situation = '', #[MapQueryParameter] string $filtre = ''): Response
    {
        return RepriseController::telechargement($export->csv($this->navires->rechercher($q, $situation, $filtre, 1, null)['navires']), 'text/csv; charset=UTF-8', \sprintf('navires-%s.csv', $clock->now()->format('Y-m-d')));
    }

    #[Route('/{id}/historique.pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Navire $navire, ExportNavires $export): Response
    {
        return RepriseController::telechargement($export->pdf($navire), 'application/pdf', \sprintf('historique-%s.pdf', $navire->getNomCompare() ?: $navire->getId()));
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, #[CurrentUser] Utilisateur $utilisateur, #[MapQueryParameter] ?int $proprietaire = null): Response
    {
        $navire = new Navire();
        $form = $this->createForm(NavireType::class, $navire, ['avec_proprietaire' => true]);

        if (null !== $proprietaire && $connu = $this->proprietaires->find($proprietaire)) {
            $form->get('proprietaire')->setData(['connu' => $connu, 'nouveau' => null]);
        }

        $form->handleRequest($request);
        $ressemblants = $memes = [];

        if ($form->isSubmitted() && $form->isValid()) {
            $choix = $form->get('proprietaire')->getData();
            $ressemblants = $this->navires->ressemblants((string) $navire->getNom(), (string) $navire->getImmatriculation());
            $memes = isset($choix['nouveau']) ? $this->proprietaires->memesCoordonnees($choix['nouveau']->getTelephone(), $choix['nouveau']->getEmail()) : [];

            if (([] === $ressemblants && [] === $memes) || $form->get('forcer')->getData()) {
                $this->gestion->creer($navire, ChoixProprietaireType::retenu($choix), (string) $utilisateur->getPrenomNom());
                $this->addFlash('succes', 'Navire enregistré.');

                return $this->versNavire($navire);
            }

            $form->addError(new FormError('Une fiche ressemblante existe déjà. Vérifiez-la avant de continuer.'));
        }

        return $this->render('admin/navire/formulaire.html.twig', ['form' => $form, 'navire' => $navire, 'ressemblants' => $ressemblants, 'memes' => $memes]);
    }

    /** Fragment affiché pendant la saisie. */
    #[Route('/ressemblants', name: 'ressemblants', methods: ['GET'])]
    public function ressemblants(
        #[MapQueryParameter] string $nom = '',
        #[MapQueryParameter] string $immatriculation = '',
        #[MapQueryParameter] string $telephone = '',
        #[MapQueryParameter] string $email = '',
        #[MapQueryParameter] ?int $sauf = null,
    ): Response {
        return $this->render('admin/navire/_ressemblants.html.twig', [
            'ressemblants' => $this->navires->ressemblants($nom, $immatriculation, $sauf),
            'memes' => $this->proprietaires->memesCoordonnees($telephone, $email),
        ]);
    }

    #[Route('/{id}', name: 'voir', methods: ['GET', 'POST'])]
    public function voir(
        Navire $navire,
        Request $request,
        Historique $historique,
        InterventionRepository $interventions,
        RappelEntretienRepository $rappels,
        ManutentionRepository $manutentions,
        #[MapQueryParameter] string $type = '',
        #[MapQueryParameter] string $annee = '',
    ): Response
    {
        $form = $this->createFormBuilder()
            ->add('proprietaire', ChoixProprietaireType::class, ['label' => false])
            ->add('forcer', CheckboxType::class, ['label' => "J'ai vérifié, c'est bien une autre personne", 'required' => false])
            ->getForm()->handleRequest($request);
        $memes = [];

        if ($form->isSubmitted() && $form->isValid()) {
            $choix = $form->get('proprietaire')->getData();
            $memes = isset($choix['nouveau']) ? $this->proprietaires->memesCoordonnees($choix['nouveau']->getTelephone(), $choix['nouveau']->getEmail()) : [];

            if ([] === $memes || $form->get('forcer')->getData()) {
                $this->gestion->rattacher($navire, ChoixProprietaireType::retenu($choix));
                $this->addFlash('succes', 'Propriétaire ajouté.');

                return $this->versNavire($navire);
            }

            $form->addError(new FormError('Ce téléphone ou cet email est déjà enregistré. Choisissez la personne dans la liste.'));
        }

        $lignes = $historique->pourNavire($navire);

        return $this->render('admin/navire/voir.html.twig', [
            'navire' => $navire,
            'form' => $form,
            'memes' => $memes,
            'lignes' => Historique::filtrer($lignes, $type, $annee),
            'types' => array_intersect_key(Ticket::TYPES, array_flip(array_column($lignes, 'type'))),
            'annees' => array_values(array_unique(array_map(static fn (array $ligne) => $ligne['date']->format('Y'), $lignes))),
            'type' => $type,
            'annee' => $annee,
            'rappels' => $rappels->aFaire($navire),
            'a_prevoir' => $interventions->aPrevoir($navire),
            'manutentions' => $manutentions->duNavire($navire),
        ]);
    }

    #[Route('/{id}/modifier', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Navire $navire, Request $request, EntityManagerInterface $em): Response
    {
        $avant = [$navire->getNomCompare(), $navire->getImmatriculationComparee()];
        $titre = $navire->getNom();
        $form = $this->createForm(NavireType::class, $navire)->handleRequest($request);
        $ressemblants = [];

        if ($form->isSubmitted() && $form->isValid()) {
            // Une ressemblance déjà acceptée n'est pas redemandée à chaque modification
            if ($avant !== [$navire->getNomCompare(), $navire->getImmatriculationComparee()]) {
                $ressemblants = $this->navires->ressemblants((string) $navire->getNom(), (string) $navire->getImmatriculation(), $navire->getId());
            }

            if ([] === $ressemblants || $form->get('forcer')->getData()) {
                $navire->verifier();
                $em->flush();
                $this->addFlash('succes', 'Navire enregistré.');

                return $this->versNavire($navire);
            }

            $form->addError(new FormError('Une fiche ressemblante existe déjà. Vérifiez-la avant de continuer.'));
        }

        return $this->render('admin/navire/formulaire.html.twig', ['form' => $form, 'navire' => $navire, 'titre' => $titre, 'ressemblants' => $ressemblants, 'memes' => []]);
    }

    #[Route('/{id}/verifier', name: 'verifier', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function verifier(Navire $navire, EntityManagerInterface $em): Response
    {
        $navire->verifier();
        $em->flush();
        $this->addFlash('succes', 'Fiche vérifiée.');

        return $this->versNavire($navire);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Navire $navire): Response
    {
        $this->gestion->supprimer($navire);
        $this->addFlash('succes', \sprintf('« %s » est supprimé. La fiche du propriétaire est conservée.', $navire->getNom()));

        return $this->redirectToRoute('admin_navire_liste', [], Response::HTTP_SEE_OTHER);
    }

    /** Possible à tout moment : un navire peut rester sans propriétaire en attendant le nouveau. */
    #[Route('/{id}/proprietaires/{propriete}/detacher', name: 'detacher', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function detacher(Navire $navire, #[MapEntity(mapping: ['propriete' => 'id', 'id' => 'navire'])] ProprieteNavire $propriete, Request $request): Response
    {
        $saisie = $request->getPayload();
        $proprietaire = $propriete->getProprietaire();
        $le = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie->getString('le')) ?: null;
        $erreur = $saisie->getBoolean('erreur');

        if (!$propriete->estActuelle()) {
            $this->addFlash('erreur', \sprintf('%s est déjà un ancien propriétaire.', $proprietaire->getNom()));
        } elseif (!$erreur && null !== $refus = $this->gestion->dateRefusee([$propriete], $le)) {
            $this->addFlash('erreur', $refus);
        } else {
            $this->gestion->detacher($propriete, $erreur ? null : $le);
            $this->addFlash('succes', \sprintf('%s est détaché de « %s ».%s', $proprietaire->getNom(), $navire->getNom(), $navire->getProprietaires() ? '' : " Ce navire n'a plus de propriétaire."));
        }

        return 'proprietaire' === $saisie->getString('retour')
            ? $this->redirectToRoute('admin_navire_proprietaire_modifier', ['id' => $proprietaire->getId()], Response::HTTP_SEE_OTHER)
            : $this->versNavire($navire);
    }

    /** Vente du navire : l'ancien propriétaire garde ses dates, l'historique technique reste au navire. */
    #[Route('/{id}/changer-proprietaire', name: 'changer_proprietaire', methods: ['GET', 'POST'])]
    public function changerProprietaire(Navire $navire, Request $request, ClockInterface $clock): Response
    {
        $form = $this->createForm(ChangementProprietaireType::class, ['le' => $clock->now()->setTime(0, 0)], ['navire' => $navire])->handleRequest($request);
        $memes = [];

        if ($form->isSubmitted() && $form->isValid()) {
            ['le' => $le, 'partants' => $partants, 'proprietaire' => $choix] = $form->getData();
            $nouveau = ChoixProprietaireType::retenu($choix);
            $memes = isset($choix['nouveau']) ? $this->proprietaires->memesCoordonnees($nouveau->getTelephone(), $nouveau->getEmail()) : [];

            if (\in_array($nouveau, $navire->getProprietaires(), true)) {
                $form->addError(new FormError(\sprintf('%s possède déjà ce navire.', $nouveau->getNom())));
            } elseif (null !== $refus = $this->gestion->dateRefusee($partants, $le)) {
                $form->addError(new FormError($refus));
            } elseif ([] !== $memes && !$form->get('forcer')->getData()) {
                $form->addError(new FormError('Ce téléphone ou cet email est déjà enregistré. Choisissez la personne dans la liste.'));
            } else {
                $this->gestion->changerProprietaire($navire, $partants, $nouveau, $le);
                $this->addFlash('succes', \sprintf('%s est le nouveau propriétaire. Tout l\'historique du navire est conservé.', $nouveau->getNom()));

                return $this->versNavire($navire);
            }
        }

        return $this->render('admin/navire/changer_proprietaire.html.twig', ['navire' => $navire, 'form' => $form, 'memes' => $memes]);
    }

    /** Aperçu, puis fusion : {id} est la fiche gardée, « avec » celle qui disparaît. */
    #[Route('/{id}/fusionner', name: 'fusionner', methods: ['GET', 'POST'])]
    public function fusionner(Navire $navire, Request $request, Fusions $fusions, #[MapQueryParameter] ?int $avec = null): Response
    {
        $autre = null === $avec ? null : $this->navires->find($avec);

        if ($autre === $navire) {
            $autre = null;
        }

        if (null === $autre) {
            return $this->render('admin/navire/fusionner.html.twig', [
                'navire' => $navire, 'autre' => null,
                'ressemblants' => $this->navires->ressemblants((string) $navire->getNom(), (string) $navire->getImmatriculation(), $navire->getId()),
            ]);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('submit', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $id = $navire->getId();
            $choix = $request->getPayload()->all('choix');
            $fusions->fusionner($navire, $autre, array_map(strval(...), array_keys($choix, 'autre', true)));
            $this->addFlash('succes', 'Les deux fiches sont réunies.');

            return $this->redirectToRoute('admin_navire_voir', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/navire/fusionner.html.twig', [
            'navire' => $navire, 'autre' => $autre, 'ressemblants' => [],
            'differences' => $fusions->differences($navire, $autre),
            'contenus' => [$fusions->contenu($navire), $fusions->contenu($autre)],
        ]);
    }

    #[Route('/{id}/photos', name: 'photos', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function ajouterPhotos(Navire $navire, Request $request, Galerie $galerie): Response
    {
        [$acceptees, $erreurs] = $galerie->trier($request->files->all('photos'));
        $this->gestion->ajouterPhotos($navire, $acceptees);

        foreach ($erreurs as $erreur) {
            $this->addFlash('erreur', $erreur);
        }

        // Envoi depuis le haut de la fiche : la nouvelle photo devient la principale
        if ($request->getPayload()->getBoolean('principale')) {
            if ($acceptees) {
                $this->gestion->placerPhoto($navire->getPhotos()->last(), 0);
            }

            return $this->versNavire($navire);
        }

        return $this->versNavire($navire, 'photos');
    }

    #[Route('/{id}/photos/{photo}', name: 'photo', methods: ['GET'])]
    public function photo(#[MapEntity(mapping: ['photo' => 'id', 'id' => 'navire'])] PhotoNavire $photo): BinaryFileResponse
    {
        $chemin = $this->gestion->cheminPhoto($photo);

        if (!is_file($chemin)) {
            throw $this->createNotFoundException();
        }

        return $this->file($chemin, disposition: 'inline');
    }

    #[Route('/{id}/photos/{photo}/placer', name: 'photo_placer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function placerPhoto(Navire $navire, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'navire'])] PhotoNavire $photo, Request $request): Response
    {
        $this->gestion->placerPhoto($photo, $request->getPayload()->getInt('rang'));

        return $this->versNavire($navire, 'photos');
    }

    #[Route('/{id}/photos/{photo}/supprimer', name: 'photo_supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimerPhoto(Navire $navire, #[MapEntity(mapping: ['photo' => 'id', 'id' => 'navire'])] PhotoNavire $photo): Response
    {
        $this->gestion->supprimerPhoto($photo);

        return $this->versNavire($navire, 'photos');
    }

    private function versNavire(Navire $navire, string $ancre = ''): Response
    {
        return $this->redirectToRoute('admin_navire_voir', ['id' => $navire->getId()] + ($ancre ? ['_fragment' => $ancre] : []), Response::HTTP_SEE_OTHER);
    }
}
