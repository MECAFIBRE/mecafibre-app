<?php

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Service\ImportClients;
use App\Service\Reprise;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Remplit les fiches navires avec les anciens tickets ou un fichier de clients. Toujours un aperçu avant. */
#[Route('/admin/navires', name: 'admin_navire_')]
class RepriseController extends AbstractController
{
    /** Un formulaire plus long dépasserait max_input_vars. */
    private const GROUPES_PAR_PAGE = 100;

    #[Route('/reprise', name: 'reprise', methods: ['GET'])]
    public function reprise(Reprise $reprise): Response
    {
        $groupes = $reprise->groupes();

        return $this->render('admin/navire/reprise.html.twig', ['groupes' => \array_slice($groupes, 0, self::GROUPES_PAR_PAGE), 'reste' => max(0, \count($groupes) - self::GROUPES_PAR_PAGE)]);
    }

    #[Route('/reprise', name: 'reprise_valider', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function validerReprise(Request $request, Reprise $reprise, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $choix = array_filter($request->getPayload()->all('choix'), \is_string(...));
        $nombre = $reprise->appliquer($choix, (string) $utilisateur->getPrenomNom());
        $this->addFlash($nombre ? 'succes' : 'info', $nombre ? \sprintf('Tickets rangés : %d.', $nombre) : "Rien n'a été changé.");

        return $this->redirectToRoute($nombre ? 'admin_navire_liste' : 'admin_navire_reprise', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/import', name: 'import', methods: ['GET'])]
    public function import(): Response
    {
        return $this->render('admin/navire/import.html.twig', ['analyse' => null]);
    }

    #[Route('/import/modele', name: 'import_modele', methods: ['GET'])]
    public function modele(ImportClients $import): Response
    {
        $chemin = (string) tempnam(sys_get_temp_dir(), 'modele');
        $import->ecrireModele($chemin);

        return $this->file($chemin, 'mecafibre-clients.xlsx')->deleteFileAfterSend();
    }

    #[Route('/import', name: 'import_apercu', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function apercu(Request $request, ImportClients $import): Response
    {
        $fichier = $request->files->get('fichier');
        $extension = $fichier instanceof UploadedFile ? strtolower($fichier->getClientOriginalExtension()) : '';

        try {
            if (!$fichier instanceof UploadedFile || !$fichier->isValid() || !\in_array($extension, ['xlsx', 'csv'], true)) {
                throw new \DomainException('Choisissez un fichier Excel (.xlsx) ou CSV.');
            }

            $analyse = $import->analyser($import->lire($fichier->getPathname(), $extension));
        } catch (\DomainException $erreur) {
            $this->addFlash('erreur', $erreur->getMessage());

            return $this->redirectToRoute('admin_navire_import', [], Response::HTTP_SEE_OTHER);
        }

        // Turbo n'affiche la réponse d'un envoi de formulaire que si c'est une redirection ou une erreur
        return $this->render('admin/navire/import.html.twig', [
            'analyse' => $analyse,
            'lignes' => json_encode(array_column($analyse, 'ligne'), \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
        ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/import/valider', name: 'import_valider', methods: ['POST'])]
    #[IsCsrfTokenValid('submit')]
    public function validerImport(Request $request, ImportClients $import, #[CurrentUser] Utilisateur $utilisateur): Response
    {
        $lignes = json_decode($request->getPayload()->getString('lignes'), true);
        $choisies = [];

        foreach ($request->getPayload()->all('garder') as $rang) {
            $ligne = \is_array($lignes) ? $lignes[(int) $rang] ?? null : null;

            if (\is_array($ligne)) {
                $choisies[] = array_map(static fn (string $cle) => \is_string($ligne[$cle] ?? null) ? $ligne[$cle] : '', array_combine(array_keys(ImportClients::COLONNES), array_keys(ImportClients::COLONNES)));
            }
        }

        $nombres = $import->importer($choisies, (string) $utilisateur->getPrenomNom());
        $ajouts = array_filter([
            $nombres['navires'] ? \sprintf('Navires ajoutés : %d.', $nombres['navires']) : '',
            $nombres['clients'] ? \sprintf('Clients sans bateau ajoutés : %d.', $nombres['clients']) : '',
        ]);
        $this->addFlash($ajouts ? 'succes' : 'info', implode(' ', $ajouts) ?: "Rien n'a été ajouté.");

        return $this->redirectToRoute($nombres['clients'] && !$nombres['navires'] ? 'admin_navire_proprietaire_liste' : 'admin_navire_liste', [], Response::HTTP_SEE_OTHER);
    }

    public static function telechargement(string $contenu, string $type, string $nom): Response
    {
        return new Response($contenu, headers: [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom),
        ]);
    }
}
