<?php

namespace App\Entity;

use App\Repository\DemandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DemandeRepository::class)]
class Demande
{
    public const TYPE_CONSEIL = 'conseil';
    public const TYPE_DEVIS = 'devis';
    public const TYPE_DISPONIBILITE = 'disponibilite';

    public const TYPES = [
        self::TYPE_CONSEIL => 'Conseil technique',
        self::TYPE_DEVIS => 'Devis',
        self::TYPE_DISPONIBILITE => "Disponibilité d'atelier ou de pièce",
    ];

    public const STATUT_NOUVELLE = 'nouvelle';
    public const STATUT_EN_COURS = 'en_cours';
    public const STATUT_TRAITEE = 'traitee';

    public const STATUTS = [
        self::STATUT_NOUVELLE => 'Nouvelle',
        self::STATUT_EN_COURS => 'En cours',
        self::STATUT_TRAITEE => 'Traitée',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank(message: 'Choisissez un type de demande.')]
    private ?string $type = self::TYPE_CONSEIL;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    private ?string $nom = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Indiquez votre adresse email.')]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    private ?string $email = null;

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank(message: 'Indiquez un numéro de téléphone.')]
    private ?string $telephone = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $portAttache = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $bateauModele = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $bateauLongueur = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $motorisation = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Décrivez votre besoin.')]
    private ?string $message = null;

    /** Annonce concernée, quand la demande vient d'une fiche bateau. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Bateau $bateauConcerne = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Piece $pieceConcernee = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_NOUVELLE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $noteInterne = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $recueLe = null;

    /** @var Collection<int, PhotoClient> */
    #[ORM\OneToMany(targetEntity: PhotoClient::class, mappedBy: 'demande', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $photos;

    public function __construct()
    {
        $this->photos = new ArrayCollection();
        $this->recueLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type ?? '';
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getPortAttache(): ?string
    {
        return $this->portAttache;
    }

    public function setPortAttache(?string $portAttache): static
    {
        $this->portAttache = $portAttache;

        return $this;
    }

    public function getBateauModele(): ?string
    {
        return $this->bateauModele;
    }

    public function setBateauModele(?string $bateauModele): static
    {
        $this->bateauModele = $bateauModele;

        return $this;
    }

    public function getBateauLongueur(): ?string
    {
        return $this->bateauLongueur;
    }

    public function setBateauLongueur(?string $bateauLongueur): static
    {
        $this->bateauLongueur = $bateauLongueur;

        return $this;
    }

    public function getMotorisation(): ?string
    {
        return $this->motorisation;
    }

    public function setMotorisation(?string $motorisation): static
    {
        $this->motorisation = $motorisation;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getBateauConcerne(): ?Bateau
    {
        return $this->bateauConcerne;
    }

    public function setBateauConcerne(?Bateau $bateauConcerne): static
    {
        $this->bateauConcerne = $bateauConcerne;

        return $this;
    }

    public function getPieceConcernee(): ?Piece
    {
        return $this->pieceConcernee;
    }

    public function setPieceConcernee(?Piece $pieceConcernee): static
    {
        $this->pieceConcernee = $pieceConcernee;

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getStatutLibelle(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function getNoteInterne(): ?string
    {
        return $this->noteInterne;
    }

    public function setNoteInterne(?string $noteInterne): static
    {
        $this->noteInterne = $noteInterne;

        return $this;
    }

    /** @return Collection<int, PhotoClient> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function getRecueLe(): ?\DateTimeImmutable
    {
        return $this->recueLe;
    }
}
