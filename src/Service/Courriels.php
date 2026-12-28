<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Ticket;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/** Messages envoyés à l'atelier et au client. Une panne d'envoi ne fait jamais perdre une demande. */
class Courriels
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%courriel_atelier%')]
        private readonly string $atelier,
    ) {
    }

    public function demandeRecue(Ticket|Demande $recue): void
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

        $this->envoyer((new TemplatedEmail())
            ->to(new Address((string) $recue->getEmail(), $nom))
            ->replyTo($this->atelier)
            ->subject('Votre demande est bien reçue')
            ->textTemplate('courriels/client.txt.twig')
            ->context(['recue' => $recue, 'est_ticket' => $ticket]));
    }

    private function envoyer(TemplatedEmail $message): void
    {
        try {
            $this->mailer->send($message->from(new Address($this->atelier, 'MECAFIBRE')));
        } catch (\Throwable $erreur) {
            $this->logger->error("Le message n'a pas pu être envoyé.", ['exception' => $erreur]);
        }
    }
}
