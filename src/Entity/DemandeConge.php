<?php

namespace App\Entity;

use App\Repository\DemandeCongeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Absence demandée par un salarié sur la tablette, ou saisie par un responsable.
 * Aucun champ ne permet d'écrire un motif : une raison médicale ne doit pas être enregistrée.
 */
#[ORM\Entity(repositoryClass: DemandeCongeRepository::class)]
#[ORM\Index(name: 'idx_demande_conge_statut', fields: ['statut'])]
class DemandeConge
{
    public const EN_ATTENTE = 'en_attente';
    public const ACCEPTEE = 'acceptee';
    public const REFUSEE = 'refusee';
    public const ANNULEE = 'annulee';

    public const STATUTS = [
        self::EN_ATTENTE => 'En attente',
        self::ACCEPTEE => 'Accepté',
        self::REFUSEE => 'Refusé',
        self::ANNULEE => 'Annulé',
    ];

    public const CONGES_PAYES = 'conges_payes';
    public const REPOS = 'repos_compensateur';
    public const SANS_SOLDE = 'sans_solde';
    public const EVENEMENT_FAMILIAL = 'evenement_familial';
    public const MALADIE = 'maladie';
    public const ACCIDENT_TRAVAIL = 'accident_travail';

    /** Ce qu'un salarié peut demander. */
    public const TYPES_DEMANDE = [
        self::CONGES_PAYES => 'Congés payés',
        self::REPOS => 'Repos compensateur',
        self::SANS_SOLDE => 'Congé sans solde',
        self::EVENEMENT_FAMILIAL => 'Événement familial',
    ];

    /** Les arrêts ne se demandent pas : un responsable les saisit. */
    public const TYPES = self::TYPES_DEMANDE + [
        self::MALADIE => 'Maladie',
        self::ACCIDENT_TRAVAIL => 'Accident du travail',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez un salarié.')]
    private ?Intervenant $intervenant = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(callback: 'codesTypes', message: "Choisissez le type d'absence.")]
    private string $type = self::CONGES_PAYES;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Indiquez le premier jour.')]
    private ?\DateTimeImmutable $debut = null;

    /** Dernier jour d'absence, compris. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Indiquez le dernier jour.')]
    #[Assert\GreaterThanOrEqual(propertyPath: 'debut', message: 'Le dernier jour doit suivre le premier.')]
    private ?\DateTimeImmutable $fin = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::EN_ATTENTE;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reponse = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $decideePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decideeLe = null;

    /** Faux quand une décision attend d'être lue par le salarié. */
    #[ORM\Column(options: ['default' => true])]
    private bool $reponseVue = true;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIntervenant(): ?Intervenant
    {
        return $this->intervenant;
    }

    public function setIntervenant(?Intervenant $intervenant): static
    {
        $this->intervenant = $intervenant;

        return $this;
    }

    public function getType(): string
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
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getDebut(): ?\DateTimeImmutable
    {
        return $this->debut;
    }

    public function setDebut(?\DateTimeImmutable $debut): static
    {
        $this->debut = $debut?->setTime(0, 0);

        return $this;
    }

    public function getFin(): ?\DateTimeImmutable
    {
        return $this->fin;
    }

    public function setFin(?\DateTimeImmutable $fin): static
    {
        $this->fin = $fin?->setTime(0, 0);

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getStatutLibelle(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function enAttente(): bool
    {
        return self::EN_ATTENTE === $this->statut;
    }

    public function decider(string $statut, string $auteur, \DateTimeImmutable $le, ?string $reponse = null): static
    {
        $this->statut = $statut;
        $this->decideePar = $auteur;
        $this->decideeLe = $le;
        $this->reponse = $reponse;
        $this->reponseVue = false;

        return $this;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function getDecideePar(): ?string
    {
        return $this->decideePar;
    }

    public function getDecideeLe(): ?\DateTimeImmutable
    {
        return $this->decideeLe;
    }

    public function isReponseVue(): bool
    {
        return $this->reponseVue;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function couvre(\DateTimeImmutable $jour): bool
    {
        return $this->debut <= $jour && $jour <= $this->fin;
    }

    /** @return list<string> */
    public static function codesTypes(): array
    {
        return array_keys(self::TYPES);
    }
}
