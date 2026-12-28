<?php

namespace App\Command;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Repository\TicketRepository;
use App\Service\GestionTickets;
use App\Service\JoursOuvres;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[AsCommand('app:demo:charger', 'Ajoute une équipe et des tickets fictifs pour essayer (développement seulement)')]
class ChargerDemoCommand
{
    private const COULEURS = ['#14407f', '#b8390f', '#5a3d8a', '#17705a', '#8a5a00', '#7a1f4d'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TicketRepository $tickets,
        private readonly GestionTickets $gestion,
        private readonly JoursOuvres $joursOuvres,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @param list<string> $prenoms */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument("Prénoms de l'équipe, quatre au minimum")] array $prenoms = ['Mikel', 'Julien', 'Nora', 'Paul'],
    ): int {
        if (\count($prenoms) < 4) {
            $io->error('Indiquez au moins quatre prénoms, ou aucun.');

            return Command::INVALID;
        }

        if ($this->tickets->count()) {
            $io->error('Il y a déjà des tickets : rien n\'a été ajouté.');

            return Command::FAILURE;
        }

        $specialites = [['mecanique', 'entretien'], ['composite', 'carenage'], ['electronique', 'hydraulique'], ['electronique', 'entretien']];
        $equipe = [];

        foreach (array_values($prenoms) as $i => $prenom) {
            $equipe[] = $intervenant = (new Intervenant())->setPrenom($prenom)->setCouleur(self::COULEURS[$i % \count(self::COULEURS)])->setSpecialites($specialites[$i % 4]);
            $this->em->persist($intervenant);
        }

        $jour = $this->joursOuvres->prochain($this->clock->now()->setTime(8, 0));
        $demain = $this->joursOuvres->prochain($jour->modify('+1 day'));

        $this->ticket('Jecrhys', 'I49', 'mecanique', "Le moteur démarre puis cale au bout de deux minutes. Le plein venait d'être fait.", 'Marc', 'Etcheverry', true);
        $this->ticket('Itsas Lore', 'C12', 'electronique', "Les feux de navigation ne s'allument plus. Fusible déjà remplacé.", 'Claire', 'Dubois');
        $this->ticket('Petit Prince', 'I07', 'autre', 'Vente du bateau : demande une estimation sur place.', 'Alain', 'Morel');

        $bakea = $this->ticket('Bakea', 'F31', 'composite', "Éclat de gelcoat à l'étrave après un choc au ponton, environ 10 cm.", 'Sophie', 'Lafitte');
        $this->gestion->estimer($bakea, 240, 'Démo');

        $this->gestion->planifier($this->ticket('Albatros', 'B18', 'entretien', "Vidange, filtres et contrôle de la turbine avant l'hiver.", 'Paul', 'Garat'), $equipe[0], $jour->setTime(14, 0), 180, 'Démo');
        $this->gestion->planifier($this->ticket('Ondine', 'I22', 'carenage', 'Carénage complet et antifouling.', 'Hélène', 'Roux'), $equipe[1], $demain, 960, 'Démo');

        $kaiku = $this->ticket('Kaiku', 'D05', 'electronique', 'La pompe de cale ne se déclenche plus toute seule.', 'Jean', 'Salaberry', true);
        $this->gestion->planifier($kaiku, $equipe[2], $jour->setTime(9, 0), 120, 'Démo');
        $this->gestion->demarrer($kaiku, $equipe[2]->getPrenom());

        $nahia = $this->ticket('Nahia', 'E09', 'electronique', 'Remplacer le coupe-batterie, contacts oxydés.', 'Yves', 'Lambert');
        $this->gestion->planifier($nahia, $equipe[3], $jour->setTime(14, 0), 120, 'Démo');
        $this->gestion->bloquer($nahia, 'piece', $equipe[3]->getPrenom());

        $mistral = $this->ticket('Mistral', 'A14', 'hydraulique', 'Direction dure à tribord, fuite probable.', 'Anne', 'Petit');
        $this->gestion->planifier($mistral, $equipe[0], $jour->setTime(8, 0), 120, 'Démo');
        $this->gestion->terminer($mistral, 90, $equipe[0]->getPrenom());

        $io->success(\sprintf('%d intervenants et %d tickets ajoutés.', \count($equipe), $this->tickets->count()));

        return Command::SUCCESS;
    }

    private function ticket(string $bateau, string $place, string $type, string $description, string $prenom, string $nom, bool $urgent = false): Ticket
    {
        // 06 39 98 : plage réservée aux numéros fictifs
        $ticket = (new Ticket())
            ->setBateauNom($bateau)->setPlace($place)->setType($type)->setDescription($description)
            ->setPrenom($prenom)->setNom($nom)->setUrgent($urgent)
            ->setTelephone(\sprintf('06 39 98 %02d %02d', \strlen($nom) * 7, \strlen($bateau) * 9))
            ->setEmail('client@example.com');
        $this->gestion->creer($ticket, 'Démo');

        return $ticket;
    }
}
