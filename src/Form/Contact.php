<?php

namespace App\Form;

use App\Entity\Ticket;
use Symfony\Component\Validator\Constraints as Assert;

/** Saisie du formulaire public. Devient un ticket (intervention) ou une demande (devis, conseil). */
class Contact
{
    public const INTERVENTION = 'intervention';
    public const DEVIS = 'devis';
    public const CONSEIL = 'conseil';

    public const GENRES = [
        self::INTERVENTION => 'Une intervention',
        self::DEVIS => 'Un devis',
        self::CONSEIL => 'Un conseil ou une pièce',
    ];

    #[Assert\NotBlank(message: 'Choisissez une demande.')]
    #[Assert\Choice(callback: 'codesGenres')]
    public ?string $genre = self::INTERVENTION;

    #[Assert\NotBlank(message: 'Indiquez le nom du bateau.', groups: [self::INTERVENTION])]
    #[Assert\Length(max: 80)]
    public ?string $bateau = null;

    #[Assert\Length(max: 40)]
    public ?string $immatriculation = null;

    #[Assert\NotBlank(message: "Indiquez le ponton et la place, ou « terre » s'il est au sec.", groups: [self::INTERVENTION])]
    #[Assert\Length(max: 20)]
    public ?string $place = null;

    #[Assert\NotBlank(message: 'Choisissez un domaine.')]
    #[Assert\Choice(callback: [Ticket::class, 'codesTypes'])]
    public ?string $type = 'autre';

    public bool $urgent = false;

    public bool $present = false;

    #[Assert\Length(max: 180)]
    public ?string $modele = null;

    #[Assert\NotBlank(message: 'Décrivez votre besoin.')]
    #[Assert\Length(max: 5000)]
    public ?string $message = null;

    #[Assert\NotBlank(message: 'Indiquez votre prénom.')]
    #[Assert\Length(max: 60)]
    public ?string $prenom = null;

    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    #[Assert\Length(max: 59)]
    public ?string $nom = null;

    #[Assert\NotBlank(message: 'Indiquez un numéro de téléphone.')]
    #[Assert\Regex('/^[0-9+ ().\/-]{8,25}$/', message: "Ce numéro de téléphone n'est pas valide.")]
    public ?string $telephone = null;

    #[Assert\NotBlank(message: 'Indiquez votre adresse email.')]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    /** @return list<string> */
    public static function codesGenres(): array
    {
        return array_keys(self::GENRES);
    }
}
