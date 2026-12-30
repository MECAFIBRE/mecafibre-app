<?php

namespace App\Controller\Admin;

use App\Entity\Navire;
use App\Entity\PhotoNavire;
use App\Entity\ProprieteNavire;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use App\Form\ChoixProprietaireType;
use App\Form\NavireType;
use App\Repository\InterventionRepository;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use App\Repository\TicketRepository;
use App\Service\Galerie;
use App\Service\Historique;
use App\Service\Navires;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    public function liste(TicketRepository $tickets, #[MapQueryParameter] string $q = '', #[MapQueryParameter] string $situation = '', #[MapQueryParameter] int $page = 1): Response
    {
        $resultat = $this->navires->rechercher($q, $situation, $page);

        return $this->render('admin/navire/liste.html.twig', $resultat + [
            'q' => $q,
            'a_verifier' => $this->navires->findBy(['aVerifier' => true], ['creeLe' => 'DESC']),
            'a_valider' => $tickets->interventionsAValider(),
            'a_choisir' => $tickets->findBy(['navireAChoisir' => true, 'spam' => false], ['recuLe' => 'DESC']),
            'situation' => $situation,
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / NavireRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $navire = new Navire();
        $form = $this->createForm(NavireType::class, $navire, ['avec_proprietaire' => true])->handleRequest($request);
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
            'a_prevoir' => $interventions->aPrevoir($navire),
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

    #[Route('/{id}/proprietaires/{propriete}/retirer', name: 'detacher', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function detacher(Navire $navire, #[MapEntity(mapping: ['propriete' => 'id', 'id' => 'navire'])] ProprieteNavire $propriete): Response
    {
        if ($this->gestion->detacher($propriete)) {
            $this->addFlash('succes', 'Propriétaire retiré de ce navire.');
        } else {
            $this->addFlash('erreur', "Un navire garde toujours un propriétaire. Ajoutez d'abord le bon.");
        }

        return $this->versNavire($navire);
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
