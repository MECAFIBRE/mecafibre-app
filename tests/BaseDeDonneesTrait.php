<?php

namespace App\Tests;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

trait BaseDeDonneesTrait
{
    private function viderLaBase(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $outil = new SchemaTool($em);
        $outil->dropDatabase();
        $outil->createSchema($em->getMetadataFactory()->getAllMetadata());

        return $em;
    }

    private function intervenant(EntityManagerInterface $em, string $prenom, array $specialites = []): Intervenant
    {
        $em->persist($intervenant = (new Intervenant())->setPrenom($prenom)->setSpecialites($specialites));
        $em->flush();

        return $intervenant;
    }

    private function ticket(EntityManagerInterface $em, string $bateau = 'Jecrhys'): Ticket
    {
        $em->persist($ticket = (new Ticket())
            ->setBateauNom($bateau)->setPlace('i 49')->setType('mecanique')->setDescription('Le moteur cale.')
            ->setPrenom('Marc')->setNom('Test')->setTelephone('06 39 98 00 00'));
        $em->flush();

        return $ticket;
    }

    private function utilisateur(EntityManagerInterface $em, string $role): Utilisateur
    {
        $em->persist($utilisateur = (new Utilisateur())
            ->setEmail(strtolower($role).'@example.com')->setPrenomNom('Compte test')->setRoles([$role])->setPassword('inutilise'));
        $em->flush();

        return $utilisateur;
    }
}
