<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Reglage;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/** Messages envoyés à l'atelier et au client. Une panne d'envoi ne fait jamais perdre une demande. */
class Courriels
{
    private const ECHECS = 'courriels_echecs';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $dsn,
        #[Autowire('%courriel_atelier%')]
        private readonly string $atelier,
    ) {
    }

    /** @return bool Vrai si la confirmation est partie chez le client */
    public function demandeRecue(Ticket|Demande $recue): bool
    {
        $ticket = $recue instanceof Ticket;
        $nom = $ticket ? $recue->getClient() : (string) $recue->getNom();
        $sujet = $ticket
            ? \sprintf('%sIntervention : %s, place %s', $recue->isUrgent() ? 'URGENT. ' : '', $recue->getBateauNom(), $recue->getPlace())
            : \sprintf('%s : %s', $recue->getTypeLibelle(), $nom);

        $this->envoyer((new TemplatedEmail())
            ->to($this->atelier)
            ->replyTo(new Address((string) $recue->getEmail(), $nom))
            ->subject($sujet)
            ->textTemplate('courriels/atelier.txt.twig')
            ->context(['recue' => $recue, 'est_ticket' => $ticket]));

        return $this->envoyer((new TemplatedEmail())
            ->to(new Address((string) $recue->getEmail(), $nom))
            ->replyTo($this->atelier)
            ->subject('Votre demande est bien reçue')
            ->textTemplate('courriels/client.txt.twig')
            ->context(['recue' => $recue, 'est_ticket' => $ticket])) && $this->estRegle();
    }

    public function motDePasseOublie(Utilisateur $utilisateur, string $lien): void
    {
        $this->envoyer((new TemplatedEmail())
            ->to(new Address((string) $utilisateur->getEmail(), (string) $utilisateur->getPrenomNom()))
            ->subject('Choisir un nouveau mot de passe')
            ->textTemplate('courriels/mot_de_passe.txt.twig')
            ->context(['utilisateur' => $utilisateur, 'lien' => $lien]));
    }

    /** Un essai réussi efface l'alerte. Un envoi ordinaire ne l'efface pas : les messages perdus doivent être vus. */
    public function essayer(): bool
    {
        $parti = $this->estRegle() && $this->envoyer((new TemplatedEmail())
            ->to($this->atelier)
            ->subject("Essai d'envoi du site")
            ->text("Les emails du site fonctionnent.\n\nMECAFIBRE"));

        if ($parti && $echecs = $this->em->find(Reglage::class, self::ECHECS)) {
            $this->em->remove($echecs);
            $this->em->flush();
        }

        return $parti;
    }

    /** Avec « null:// », Symfony accepte les messages et n'envoie rien, sans erreur. */
    public function estRegle(): bool
    {
        return !str_starts_with($this->dsn, 'null:');
    }

    /** @return array{regle: bool, atelier: string, echecs: int, dernier: ?\DateTimeImmutable} */
    public function etat(): array
    {
        [$echecs, $dernier] = explode('|', $this->em->find(Reglage::class, self::ECHECS)?->getValeur() ?? '0|');

        return [
            'regle' => $this->estRegle(),
            'atelier' => $this->atelier,
            'echecs' => (int) $echecs,
            'dernier' => '' === $dernier ? null : new \DateTimeImmutable($dernier),
        ];
    }

    private function envoyer(TemplatedEmail $message): bool
    {
        try {
            $this->mailer->send($message->from(new Address($this->atelier, 'MECAFIBRE')));

            return true;
        } catch (\Throwable $erreur) {
            $this->logger->error("Le message n'a pas pu être envoyé.", ['exception' => $erreur]);
            $this->noterEchec();

            return false;
        }
    }

    private function noterEchec(): void
    {
        try {
            $reglage = $this->em->find(Reglage::class, self::ECHECS) ?? new Reglage(self::ECHECS, '');
            $this->em->persist($reglage->setValeur(((int) $reglage->getValeur() + 1).'|'.$this->clock->now()->format(\DATE_ATOM)));
            $this->em->flush();
        } catch (\Throwable $erreur) {
            $this->logger->error("L'échec d'envoi n'a pas pu être noté.", ['exception' => $erreur]);
        }
    }
}
