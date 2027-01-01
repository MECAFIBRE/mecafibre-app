<?php

namespace App\Controller;

use App\Entity\DeclarationChantier;
use App\Entity\Intervenant;
use App\Entity\Pointage;
use App\Repository\DemandeCongeRepository;
use App\Repository\IntervenantRepository;
use App\Repository\TicketRepository;
use App\Service\CodesPointage;
use App\Service\Conges;
use App\Service\DeclarationsChantier;
use App\Service\Pointages;
use App\Service\PointagesSecours;
use App\Service\SuiviEquipe;
use App\Service\Tablette;
use App\Service\ValidationsSemaine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Accueil de la tablette de l'atelier (prénom, code, menu) et pointage. La page n'existe que pour l'appareil activé une fois
 * avec l'adresse secrète : partout ailleurs elle répond « page introuvable ».
 */
#[Route('/atelier/pointage', name: 'pointage_', requirements: ['intervenant' => Requirement::DIGITS])]
class PointageController extends AbstractController
{
    /** Au-delà d'un mois, l'heure annoncée par la tablette n'est plus crédible. */
    private const SECONDES_SECOURS_MAX = 2678400;

    public function __construct(
        private readonly Tablette $tablette,
        private readonly Pointages $pointages,
        private readonly CodesPointage $codes,
        private readonly ValidationsSemaine $validations,
    ) {
    }

    #[Route('/activer/{secret}', name: 'activer', requirements: ['secret' => '[a-zA-Z0-9_-]+'], methods: ['GET'])]
    public function activer(string $secret, Request $request): Response
    {
        if (!$this->tablette->secretAttendu($secret)) {
            throw new NotFoundHttpException();
        }

        return $this->tablette->memoriser(
            $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER),
            $request,
        );
    }

    #[Route('', name: 'accueil', methods: ['GET'])]
    public function accueil(Request $request, IntervenantRepository $intervenants): Response
    {
        $this->verifierTablette($request);
        $this->tablette->quitter($request);

        return $this->render('atelier/pointage/accueil.html.twig', ['equipe' => $intervenants->actifs()]);
    }

    #[Route('/{intervenant}', name: 'code', methods: ['GET'])]
    public function code(Intervenant $intervenant, Request $request): Response
    {
        $this->verifierTablette($request);
        $this->verifierPointeur($intervenant);

        return $this->render('atelier/pointage/code.html.twig', ['intervenant' => $intervenant]);
    }

    #[Route('/{intervenant}/verifier', name: 'verifier', methods: ['POST'])]
    public function verifier(
        Intervenant $intervenant,
        Request $request,
        RateLimiterFactoryInterface $codePointageLimiter,
    ): Response {
        $this->verifierTablette($request);
        $this->verifierPointeur($intervenant);

        // Un code à quatre chiffres se devine vite : on limite les essais par salarié
        $limite = $codePointageLimiter->create('pointage-'.$intervenant->getId());

        if (!$limite->consume()->isAccepted()) {
            $this->addFlash('erreur', 'Trop de codes faux. Patientez quelques minutes ou prévenez un responsable.');

            return $this->redirectToRoute('pointage_code', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
        }

        if (!$this->codes->verifier($intervenant, (string) $request->getPayload()->get('code'))) {
            $this->addFlash('erreur', 'Code incorrect.');

            return $this->redirectToRoute('pointage_code', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
        }

        $limite->reset();
        $this->tablette->identifier($request, $intervenant);

        return $this->redirectToRoute('pointage_menu', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{intervenant}/menu', name: 'menu', methods: ['GET'])]
    public function menu(Intervenant $intervenant, Request $request, TicketRepository $tickets, Conges $conges, DemandeCongeRepository $demandes): Response
    {
        $this->tablette->exigerCode($request, $intervenant);

        return $this->render('atelier/pointage/menu.html.twig', [
            'intervenant' => $intervenant,
            'a_faire' => $tickets->nombreOuvertsPour($intervenant),
            'solde' => $conges->solde($intervenant),
            'reponses' => $demandes->count(['intervenant' => $intervenant, 'reponseVue' => false]),
        ]);
    }

    /** Heures, congés et tickets de la personne qui a tapé son code, et d'elle seule. */
    #[Route('/{intervenant}/moi', name: 'moi', methods: ['GET'])]
    public function moi(Intervenant $intervenant, Request $request, SuiviEquipe $suivi): Response
    {
        $this->tablette->exigerCode($request, $intervenant);

        return $this->render('atelier/pointage/moi.html.twig', $suivi->fiche($intervenant, $request->query->getString('lundi')));
    }

    #[Route('/{intervenant}/actions', name: 'actions', methods: ['GET'])]
    public function actions(Intervenant $intervenant, Request $request): Response
    {
        $this->tablette->exigerCode($request, $intervenant);

        $lundiPasse = $this->lundiDeLaSemainePassee();
        $validation = $this->validations->pour($intervenant, $lundiPasse);

        return $this->render('atelier/pointage/actions.html.twig', [
            'intervenant' => $intervenant,
            'preuve' => $this->tablette->preuve($intervenant, time()),
            'secondes_max' => Tablette::SECONDES_IDENTIFIE,
            'actions' => $this->pointages->actionsPossibles($intervenant),
            'minutes_jour' => $this->pointages->minutesTravaillees($intervenant, new \DateTimeImmutable('today'), new \DateTimeImmutable('tomorrow')),
            'semaine_a_valider' => $validation?->valideeParLeSalarie() ? null : $lundiPasse,
            'minutes_semaine_passee' => $this->pointages->semaine($intervenant, $lundiPasse)['travaillees'],
        ]);
    }

    #[Route('/{intervenant}/valider-ma-semaine', name: 'valider_semaine', methods: ['POST'])]
    public function validerSaSemaine(Intervenant $intervenant, Request $request): Response
    {
        $this->tablette->exigerCode($request, $intervenant, saisie: true);

        $this->validations->validerParLeSalarie($intervenant, $this->lundiDeLaSemainePassee());
        $this->tablette->quitter($request);
        $this->addFlash('succes', 'Semaine validée. Un responsable la contrôlera à son tour.');

        return $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{intervenant}/chantier', name: 'chantier', methods: ['GET'])]
    public function chantier(Intervenant $intervenant, Request $request): Response
    {
        $this->tablette->exigerCode($request, $intervenant);

        return $this->render('atelier/pointage/chantier.html.twig', ['intervenant' => $intervenant]);
    }

    #[Route('/{intervenant}/chantier/declarer', name: 'chantier_declarer', methods: ['POST'])]
    public function declarerChantier(
        Intervenant $intervenant,
        Request $request,
        DeclarationsChantier $declarations,
        ValidatorInterface $validateur,
    ): Response {
        $this->tablette->exigerCode($request, $intervenant, saisie: true);

        $saisie = $request->getPayload();
        $jour = \DateTimeImmutable::createFromFormat('Y-m-d', (string) $saisie->get('jour'));
        $debut = \DateTimeImmutable::createFromFormat('H:i', (string) $saisie->get('debut'));
        $fin = \DateTimeImmutable::createFromFormat('H:i', (string) $saisie->get('fin'));

        if (!$jour || !$debut || !$fin || $fin <= $debut) {
            $this->addFlash('erreur', "Vérifiez la date et les heures : la fin doit suivre le début.");

            return $this->redirectToRoute('pointage_chantier', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
        }

        $declaration = (new DeclarationChantier())
            ->setIntervenant($intervenant)
            ->setJour($jour->setTime(0, 0))
            ->setDebut($debut)
            ->setFin($fin)
            ->setMinutesPause(max(0, $saisie->getInt('pause')))
            ->setChantier(trim((string) $saisie->get('chantier')));

        if (\count($validateur->validate($declaration)) > 0) {
            $this->addFlash('erreur', 'Indiquez le bateau ou le lieu du chantier.');

            return $this->redirectToRoute('pointage_chantier', ['intervenant' => $intervenant->getId()], Response::HTTP_SEE_OTHER);
        }

        $declarations->deposer($declaration);
        $this->tablette->quitter($request);
        $this->addFlash('succes', 'Heures de chantier déclarées. Un responsable doit les valider pour qu\'elles comptent.');

        return $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER);
    }

    private function lundiDeLaSemainePassee(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('monday last week'))->setTime(0, 0);
    }

    #[Route('/{intervenant}/enregistrer', name: 'enregistrer', methods: ['POST'])]
    public function enregistrer(Intervenant $intervenant, Request $request): Response
    {
        $this->tablette->exigerCode($request, $intervenant);

        $type = (string) $request->getPayload()->get('type');
        $cle = trim((string) $request->getPayload()->get('cle'));

        // Vérifié avant l'enchaînement des étapes : un pointage renvoyé après une coupure arrive
        // alors que la journée a déjà avancé, et il doit être reconnu, pas refusé.
        if ($this->pointages->dejaRecu($cle)) {
            $this->tablette->quitter($request);
            $this->addFlash('succes', 'Ce pointage était déjà enregistré.');

            return $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER);
        }

        if (!\in_array($type, $this->pointages->actionsPossibles($intervenant), true)) {
            $this->addFlash('erreur', "Cette action n'est plus possible. Reprenez depuis votre prénom.");

            return $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER);
        }

        $pointage = $this->pointages->enregistrer(
            $intervenant,
            $type,
            $intervenant->getPrenom() ?? '',
            '' !== $cle ? $cle : bin2hex(random_bytes(16)),
        );

        $this->tablette->quitter($request);

        $this->addFlash('succes', $pointage
            ? sprintf('%s enregistré à %s.', Pointage::TYPES[$type], $pointage->getMoment()->format('H\hi'))
            : 'Ce pointage était déjà enregistré.');

        return $this->redirectToRoute('pointage_accueil', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Reçoit les pointages envoyés par la page, tout de suite ou après une coupure. L'heure retenue est
     * celle de l'appui : l'heure d'ouverture de la page, connue du serveur, plus les secondes comptées par la tablette.
     * L'ordre des étapes n'est pas contrôlé ici : un vrai pointage arrivé en retard ne doit pas être perdu.
     */
    #[Route('/{intervenant}/recevoir', name: 'recevoir', methods: ['POST'])]
    public function recevoir(Intervenant $intervenant, Request $request): JsonResponse
    {
        $this->verifierTablette($request);

        $saisie = $request->getPayload();
        $type = $saisie->getString('type');
        $cle = $saisie->getString('cle');
        $secondes = $saisie->getString('secondes');
        $identifieA = $this->tablette->lirePreuve($intervenant, $saisie->getString('preuve'));

        if (null === $identifieA
            || !isset(Pointage::TYPES[$type])
            || !preg_match('/^[0-9a-zA-Z-]{16,64}$/D', $cle)
            || !preg_match('/^\d{1,3}$/D', $secondes)
            || (int) $secondes > Tablette::SECONDES_IDENTIFIE
            || $identifieA + (int) $secondes > time() + 5) {
            return new JsonResponse(['recu' => false], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $moment = (new \DateTimeImmutable('@'.($identifieA + (int) $secondes)))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $this->pointages->enregistrer($intervenant, $type, $intervenant->getPrenom() ?? '', $cle, $moment);

        // Envoi direct : le salarié est encore devant l'écran, on lui confirme et on ferme son accès
        if ($this->tablette->estIdentifie($request, $intervenant, saisie: true)) {
            $this->tablette->quitter($request);
            $this->addFlash('succes', \sprintf('%s enregistré à %s.', Pointage::TYPES[$type], $moment->format('H\hi')));
        }

        return new JsonResponse(['recu' => true]);
    }

    /**
     * Pointage fait alors que le réseau était déjà coupé : le code n'a pas pu être vérifié, un
     * responsable doit donc l'accepter. La tablette donne l'heure de l'appui et celle de l'envoi ;
     * seul l'écart entre les deux est retenu, pour qu'une horloge mal réglée ne fausse rien.
     */
    #[Route('/{intervenant}/secours', name: 'secours', methods: ['POST'])]
    public function secours(Intervenant $intervenant, Request $request, PointagesSecours $secours): JsonResponse
    {
        $this->verifierTablette($request);
        $this->verifierPointeur($intervenant);

        $saisie = $request->getPayload();
        $type = $saisie->getString('type');
        $cle = $saisie->getString('cle');
        $dates = [$saisie->getString('appuye_a'), $saisie->getString('envoye_a')];

        if (!isset(Pointage::TYPES[$type])
            || !preg_match('/^[0-9a-zA-Z-]{16,64}$/D', $cle)
            || 2 !== \count(preg_grep('/^\d{12,14}$/D', $dates))) {
            return new JsonResponse(['recu' => false], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $secondes = max(0, intdiv((int) $dates[1] - (int) $dates[0], 1000));

        if ($secondes > self::SECONDES_SECOURS_MAX) {
            return new JsonResponse(['recu' => false], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $secours->recevoir($intervenant, $type, new \DateTimeImmutable("-$secondes seconds"), $cle);

        return new JsonResponse(['recu' => true]);
    }

    /** Script du navigateur, limité aux pages de pointage. */
    #[Route('/hors-connexion.js', name: 'hors_connexion', methods: ['GET'])]
    public function horsConnexion(Request $request): Response
    {
        $this->verifierTablette($request);

        $reponse = $this->render('atelier/pointage/hors_connexion.js.twig');
        $reponse->headers->set('Content-Type', 'text/javascript; charset=UTF-8');
        // Le script est dans /atelier/pointage/, mais il doit aussi servir /atelier/pointage
        $reponse->headers->set('Service-Worker-Allowed', $this->generateUrl('pointage_accueil'));

        return $reponse;
    }

    private function verifierTablette(Request $request): void
    {
        if (!$this->tablette->estReconnue($request)) {
            // Page introuvable plutôt qu'accès refusé : la liste des prénoms ne doit pas se deviner
            throw new NotFoundHttpException();
        }
    }

    private function verifierPointeur(Intervenant $intervenant): void
    {
        if (!$intervenant->peutPointer()) {
            throw new NotFoundHttpException();
        }
    }
}
