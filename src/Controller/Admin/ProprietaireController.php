<?php

namespace App\Controller\Admin;

use App\Entity\Proprietaire;
use App\Entity\ProprieteNavire;
use App\Form\ProprietaireType;
use App\Repository\NavireRepository;
use App\Repository\ProprietaireRepository;
use App\Service\AnciensProprietaires;
use App\Service\Navires;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Un propriétaire se crée depuis la fiche d'un navire, ou par l'import des clients. */
#[Route('/admin/navires/proprietaires', name: 'admin_navire_proprietaire_', requirements: ['id' => Requirement::DIGITS])]
class ProprietaireController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(ProprietaireRepository $proprietaires, AnciensProprietaires $anciens, #[MapQueryParameter] string $q = '', #[MapQueryParameter] int $page = 1): Response
    {
        $resultat = $proprietaires->rechercher($q, $page);

        return $this->render('admin/proprietaire/liste.html.twig', $resultat + [
            'q' => $q,
            'annees' => $anciens->annees(),
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($resultat['total'] / ProprietaireRepository::PAR_PAGE)),
        ]);
    }

    #[Route('/conservation', name: 'conservation', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function conservation(Request $request, AnciensProprietaires $anciens): Response
    {
        $annees = $request->getPayload()->getInt('annees');

        if ($annees >= 1 && $annees <= AnciensProprietaires::ANNEES_MAX) {
            $anciens->regler($annees);
            $this->addFlash('succes', 'Durée enregistrée.');
        } else {
            $this->addFlash('erreur', \sprintf('Choisissez une durée entre 1 et %d ans.', AnciensProprietaires::ANNEES_MAX));
        }

        return $this->redirectToRoute('admin_navire_proprietaire_liste', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'modifier', methods: ['GET', 'POST'])]
    public function modifier(Proprietaire $proprietaire, Request $request, EntityManagerInterface $em, AnciensProprietaires $anciens): Response
    {
        $titre = $proprietaire->getNom();
        $form = $this->createForm(ProprietaireType::class, $proprietaire)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $proprietaire->setAVerifier(false);
            $em->flush();
            $this->addFlash('succes', 'Propriétaire enregistré.');

            return $this->redirectToRoute('admin_navire_proprietaire_modifier', ['id' => $proprietaire->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/proprietaire/formulaire.html.twig', ['form' => $form, 'proprietaire' => $proprietaire, 'titre' => $titre, 'echeance' => $anciens->echeance($proprietaire)]);
    }

    /** Le navire change de propriétaire, ou en a un de plus. */
    #[Route('/{id}/associer', name: 'associer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function associer(Proprietaire $proprietaire, Request $request, NavireRepository $navires, Navires $gestion): Response
    {
        $saisie = $request->getPayload();
        $navire = ctype_digit($saisie->getString('navire')) ? $navires->find($saisie->getInt('navire')) : null;
        $le = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie->getString('le')) ?: null;
        $partants = 'avec' === $saisie->getString('mode') ? [] : $navire?->getProprietes()->filter(static fn (ProprieteNavire $p) => $p->estActuelle())->getValues() ?? [];

        if (null === $navire) {
            $this->addFlash('erreur', 'Choisissez un navire.');
        } elseif (\in_array($proprietaire, $navire->getProprietaires(), true)) {
            $this->addFlash('erreur', \sprintf('%s possède déjà « %s ».', $proprietaire->getNom(), $navire->getNom()));
        } elseif (null !== $refus = $gestion->dateRefusee($partants, $le)) {
            $this->addFlash('erreur', $refus);
        } else {
            $gestion->changerProprietaire($navire, $partants, $proprietaire, $le);
            $this->addFlash('succes', \sprintf('« %s » est associé à %s.', $navire->getNom(), $proprietaire->getNom()));
        }

        return $this->redirectToRoute('admin_navire_proprietaire_modifier', ['id' => $proprietaire->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'supprimer', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function supprimer(Proprietaire $proprietaire, EntityManagerInterface $em): Response
    {
        if (!$proprietaire->getProprietes()->isEmpty()) {
            $this->addFlash('erreur', 'Ce propriétaire est encore relié à un navire.');

            return $this->redirectToRoute('admin_navire_proprietaire_modifier', ['id' => $proprietaire->getId()], Response::HTTP_SEE_OTHER);
        }

        $em->remove($proprietaire);
        $em->flush();
        $this->addFlash('succes', 'Propriétaire supprimé.');

        return $this->redirectToRoute('admin_navire_proprietaire_liste', [], Response::HTTP_SEE_OTHER);
    }
}
