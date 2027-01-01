<?php

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Service\Courriels;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Activation et désactivation du code à six chiffres, pour son propre compte uniquement. */
#[Route('/admin/mon-compte', name: 'admin_compte_')]
#[IsGranted('ROLE_ADMIN')]
class DoubleAuthentificationController extends AbstractController
{
    private const NOMBRE_CODES_SECOURS = 8;

    public function __construct(
        private readonly TotpAuthenticatorInterface $authentificateur,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'voir', methods: ['GET'])]
    public function voir(#[CurrentUser] Utilisateur $utilisateur, Request $request, Courriels $courriels): Response
    {
        // Le secret proposé reste en session tant que le compte n'a pas prouvé qu'il le lit bien
        $secret = $utilisateur->isTotpAuthenticationEnabled()
            ? null
            : $request->getSession()->get('secret_propose') ?? $this->proposerUnSecret($request);

        return $this->render('admin/double_authentification/compte.html.twig', [
            'secret' => $secret,
            'qr' => $secret ? $this->qrCode($utilisateur, $secret) : null,
            'courriels' => $courriels->etat(),
            'codes_secours' => $request->getSession()->remove('codes_secours'),
        ]);
    }

    #[Route('/double-authentification/activer', name: 'activer', methods: ['POST'])]
    #[IsCsrfTokenValid('double-authentification')]
    public function activer(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        if ($utilisateur->isTotpAuthenticationEnabled()) {
            return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
        }

        $secret = (string) $request->getSession()->get('secret_propose');
        $saisi = trim((string) $request->getPayload()->get('code'));

        // Vérifié sur une copie : le secret n'est enregistré que si le compte lit déjà les bons codes
        $essai = (new Utilisateur())->setSecretCode($secret);

        if ('' === $secret || !$this->authentificateur->checkCode($essai, $saisi)) {
            $this->addFlash('erreur', "Ce code ne correspond pas. Vérifiez l'heure de votre téléphone et réessayez.");

            return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
        }

        $codes = $this->fabriquerCodesSecours();
        $utilisateur->setSecretCode($secret)->setCodesSecours($codes);
        $this->em->flush();

        $request->getSession()->remove('secret_propose');
        $request->getSession()->set('codes_secours', $codes);
        $this->addFlash('succes', 'La double authentification est active. Imprimez vos codes de secours.');

        return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/double-authentification/desactiver', name: 'desactiver', methods: ['POST'])]
    #[IsCsrfTokenValid('double-authentification')]
    public function desactiver(#[CurrentUser] Utilisateur $utilisateur): Response
    {
        $utilisateur->setSecretCode(null)->setCodesSecours([]);
        $this->em->flush();
        $this->addFlash('succes', "La double authentification est désactivée. Le mot de passe seul suffit de nouveau.");

        return $this->redirectToRoute('admin_compte_voir', [], Response::HTTP_SEE_OTHER);
    }

    private function proposerUnSecret(Request $request): string
    {
        $request->getSession()->set('secret_propose', $secret = $this->authentificateur->generateSecret());

        return $secret;
    }

    /** @return string Image SVG à insérer directement dans la page */
    private function qrCode(Utilisateur $utilisateur, string $secret): string
    {
        $copie = (new Utilisateur())->setEmail((string) $utilisateur->getEmail())->setSecretCode($secret);

        return (new Builder(
            writer: new SvgWriter(),
            data: $this->authentificateur->getQRContent($copie),
            size: 220,
            margin: 0,
        ))->build()->getString();
    }

    /** @return list<string> */
    private function fabriquerCodesSecours(): array
    {
        return array_map(
            static fn () => sprintf('%04d-%04d', random_int(0, 9999), random_int(0, 9999)),
            range(1, self::NOMBRE_CODES_SECOURS),
        );
    }
}
