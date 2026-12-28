<?php

namespace App\Command;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand('app:utilisateur:creer', "Crée un compte pour l'admin, ou pour la tablette de l'atelier avec --atelier")]
class CreerUtilisateurCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hacheur,
        private readonly ValidatorInterface $validateur,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse email')] string $email,
        #[Argument('Prénom et nom')] string $prenomNom,
        #[Option("Compte limité à l'écran atelier")] bool $atelier = false,
    ): int {
        if ($this->utilisateurs->findOneBy(['email' => $email])) {
            $io->error('Un compte existe déjà avec cette adresse.');

            return Command::FAILURE;
        }

        $utilisateur = (new Utilisateur())
            ->setEmail($email)
            ->setPrenomNom($prenomNom)
            ->setRoles([$atelier ? 'ROLE_ATELIER' : 'ROLE_ADMIN']);

        $erreurs = $this->validateur->validate($utilisateur);

        if (\count($erreurs)) {
            $io->error((string) $erreurs->get(0)->getMessage());

            return Command::FAILURE;
        }

        $motDePasse = (string) $io->askHidden('Mot de passe (laisser vide pour en générer un)');

        if ('' === $motDePasse) {
            $motDePasse = bin2hex(random_bytes(8));
            $io->writeln("Mot de passe généré : $motDePasse");
        }

        $this->em->persist($utilisateur->setPassword($this->hacheur->hashPassword($utilisateur, $motDePasse)));
        $this->em->flush();
        $io->success("Compte créé pour $email.");

        return Command::SUCCESS;
    }
}
