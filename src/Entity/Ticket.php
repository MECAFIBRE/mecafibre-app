<?php

namespace App\Entity;

use App\Repository\TicketRepository;
use App\Service\Format;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Demande d'intervention sur un bateau. Les passages d'un statut à l'autre sont décrits
 * dans config/packages/workflow.yaml et se font par App\Service\GestionTickets.
 */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\Index(name: 'idx_ticket_statut', fields: ['statut'])]
#[ORM\Index(name: 'idx_ticket_debut_prevu', fields: ['debutPrevu'])]
class Ticket
{
    public const TYPES = [
        'mecanique' => 'Mécanique',
        'electronique' => 'Électronique et électricité',
        'composite' => 'Composite et coque',
        'entretien' => 'Entretien courant',
        'carenage' => 'Carénage et antifouling',
        'hydraulique' => 'Hydraulique',
        'autre' => 'Autre',
    ];

    public const STATUT_NOUVEAU = 'nouveau';
    public const STATUT_ESTIME = 'estime';
    public const STATUT_ATTENTE_PIECES = 'attente_pieces';
    public const STATUT_PLANIFIE = 'planifie';
    public const STATUT_EN_COURS = 'en_cours';
    public const STATUT_STANDBY = 'standby';
    public const STATUT_TERMINE = 'termine';

    public const STATUTS = [
        self::STATUT_NOUVEAU => 'Nouveau',
        self::STATUT_ESTIME => 'Estimé',
        self::STATUT_ATTENTE_PIECES => 'En attente de pièces',
        self::STATUT_PLANIFIE => 'Planifié',
        self::STATUT_EN_COURS => 'En cours',
        self::STATUT_STANDBY => 'En stand-by',
        self::STATUT_TERMINE => 'Terminé',
    ];

    public const MOTIFS_STANDBY = [
        'piece' => 'Pièce manquante',
        'client' => 'Client absent',
        'meteo' => 'Mauvais temps',
        'aide' => "Besoin d'aide",
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez le nom du bateau.')]
    #[Assert\Length(max: 80)]
    private ?string $bateauNom = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $immatriculation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Navire $navire = null;

    /** Des fiches ressemblent à ce bateau : l'admin doit choisir. */
    #[ORM\Column(options: ['default' => false])]
    private bool $navireAChoisir = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $spam = false;

    /** L'admin ne veut pas en faire une intervention dans l'historique du navire. */
    #[ORM\Column(options: ['default' => false])]
    private bool $sansIntervention = false;

    /** Ponton et numéro de place, par exemple I49. */
    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Indiquez le ponton et la place.')]
    #[Assert\Length(max: 20)]
    private ?string $place = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $bateauModele = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(callback: 'codesTypes', message: "Choisissez un type d'intervention.")]
    #[Assert\NotBlank(message: "Choisissez un type d'intervention.")]
    private ?string $type = null;

    #[ORM\Column]
    private bool $urgent = false;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Décrivez le problème.')]
    private ?string $description = null;

    #[ORM\Column(length: 80)]
    #[Assert\Length(max: 80)]
    private ?string $prenom = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez le nom.')]
    #[Assert\Length(max: 80)]
    private ?string $nom = null;

    #[ORM\Column(length: 40)]
    #[Assert\Length(max: 40)]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /** Le client veut être à bord pendant l'intervention. */
    #[ORM\Column]
    private bool $clientPresent = false;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_NOUVEAU;

    /** Durée estimée, en minutes. */
    #[ORM\Column(nullable: true)]
    private ?int $dureeEstimee = null;

    /** Temps réellement passé, en minutes : le total de toutes les personnes. */
    #[ORM\Column(nullable: true)]
    private ?int $dureeReelle = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $debutPrevu = null;

    /** @var Collection<int, AffectationTicket> */
    #[ORM\OneToMany(targetEntity: AffectationTicket::class, mappedBy: 'ticket', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $affectations;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $motifStandby = null;

    /** Ce que l'atelier attend avant d'attribuer le ticket. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $piecesAttendues = null;

    #[ORM\Column]
    private \DateTimeImmutable $recuLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $termineLe = null;

    /** Clé secrète de la page de suivi envoyée au client. Vide pour les tickets d'avant cette page. */
    #[ORM\Column(length: 32, unique: true, nullable: true)]
    private ?string $jeton = null;

    /** @var Collection<int, PhotoClient> */
    #[ORM\OneToMany(targetEntity: PhotoClient::class, mappedBy: 'ticket', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $photos;

    /** @var Collection<int, NoteTicket> */
    #[ORM\OneToMany(targetEntity: NoteTicket::class, mappedBy: 'ticket', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $notes;

    /** @var Collection<int, EvenementTicket> */
    #[ORM\OneToMany(targetEntity: EvenementTicket::class, mappedBy: 'ticket', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'DESC'])]
    private Collection $evenements;

    public function __construct()
    {
        $this->recuLe = new \DateTimeImmutable();
        $this->jeton = bin2hex(random_bytes(16));
        $this->affectations = new ArrayCollection();
        $this->photos = new ArrayCollection();
        $this->notes = new ArrayCollection();
        $this->evenements = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBateauNom(): ?string
    {
        return $this->bateauNom;
    }

    public function setBateauNom(string $bateauNom): static
    {
        $this->bateauNom = $bateauNom;

        return $this;
    }

    public function getImmatriculation(): ?string
    {
        return $this->immatriculation;
    }

    public function setImmatriculation(?string $immatriculation): static
    {
        $this->immatriculation = $immatriculation;

        return $this;
    }

    public function getNavire(): ?Navire
    {
        return $this->navire;
    }

    public function setNavire(?Navire $navire): static
    {
        $this->navire = $navire;
        $this->navireAChoisir = false;

        return $this;
    }

    public function isNavireAChoisir(): bool
    {
        return $this->navireAChoisir;
    }

    public function setNavireAChoisir(bool $navireAChoisir): static
    {
        $this->navireAChoisir = $navireAChoisir;

        return $this;
    }

    public function isSpam(): bool
    {
        return $this->spam;
    }

    public function setSpam(bool $spam): static
    {
        $this->spam = $spam;

        return $this;
    }

    public function isSansIntervention(): bool
    {
        return $this->sansIntervention;
    }

    public function setSansIntervention(bool $sansIntervention): static
    {
        $this->sansIntervention = $sansIntervention;

        return $this;
    }

    public function getPlace(): ?string
    {
        return $this->place;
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

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function isUrgent(): bool
    {
        return $this->urgent;
    }

    public function setUrgent(bool $urgent): static
    {
        $this->urgent = $urgent;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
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

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function isClientPresent(): bool
    {
        return $this->clientPresent;
    }

    public function setClientPresent(bool $clientPresent): static
    {
        $this->clientPresent = $clientPresent;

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

    public function getDureeEstimee(): ?int
    {
        return $this->dureeEstimee;
    }

    public function setDureeEstimee(?int $dureeEstimee): static
    {
        $this->dureeEstimee = $dureeEstimee;

        return $this;
    }

    public function getDureeReelle(): ?int
    {
        return $this->dureeReelle;
    }

    public function setDureeReelle(?int $dureeReelle): static
    {
        $this->dureeReelle = $dureeReelle;

        return $this;
    }

    public function getDebutPrevu(): ?\DateTimeImmutable
    {
        return $this->debutPrevu;
    }

    public function setDebutPrevu(?\DateTimeImmutable $debutPrevu): static
    {
        $this->debutPrevu = $debutPrevu;

        return $this;
    }

    /** @return Collection<int, AffectationTicket> */
    public function getAffectations(): Collection
    {
        return $this->affectations;
    }

    public function affectationDe(Intervenant $intervenant): ?AffectationTicket
    {
        return $this->affectations->findFirst(static fn (int $rang, AffectationTicket $a) => $a->getIntervenant() === $intervenant);
    }

    /** @return list<Intervenant> Personnes attribuées, ou seulement celles qui n'ont pas fini leur part */
    public function getIntervenants(bool $enAttente = false): array
    {
        $affectations = $enAttente ? $this->affectations->filter(static fn (AffectationTicket $a) => !$a->isFini()) : $this->affectations;

        return array_values($affectations->map(static fn (AffectationTicket $a) => $a->getIntervenant())->toArray());
    }

    /** Prénoms à afficher : « Mikel et Nora ». */
    public function getEquipe(bool $enAttente = false): string
    {
        return Format::liste(array_map(static fn (Intervenant $i) => (string) $i->getPrenom(), $this->getIntervenants($enAttente)));
    }

    /**
     * Remplace l'équipe. Une personne retirée qui a déjà indiqué son temps reste sur le ticket, pour ne pas perdre ses heures.
     *
     * @param list<Intervenant> $equipe
     */
    public function attribuerA(array $equipe, \DateTimeImmutable $le): static
    {
        foreach ($this->affectations->toArray() as $affectation) {
            if (\in_array($affectation->getIntervenant(), $equipe, true)) {
                $affectation->reprendre();
            } elseif (null === $affectation->getMinutes()) {
                $this->affectations->removeElement($affectation);
            } else {
                $affectation->finir($affectation->getMinutes(), $le);
            }
        }

        foreach ($equipe as $intervenant) {
            if (null === $this->affectationDe($intervenant)) {
                $this->affectations->add(new AffectationTicket($this, $intervenant));
            }
        }

        return $this;
    }

    public function getPiecesAttendues(): ?string
    {
        return $this->piecesAttendues;
    }

    public function setPiecesAttendues(?string $piecesAttendues): static
    {
        $this->piecesAttendues = $piecesAttendues;

        return $this;
    }

    public function getMotifStandby(): ?string
    {
        return $this->motifStandby;
    }

    public function setMotifStandby(?string $motifStandby): static
    {
        $this->motifStandby = $motifStandby;

        return $this;
    }

    public function getRecuLe(): \DateTimeImmutable
    {
        return $this->recuLe;
    }

    public function getTermineLe(): ?\DateTimeImmutable
    {
        return $this->termineLe;
    }

    public function setTermineLe(?\DateTimeImmutable $termineLe): static
    {
        $this->termineLe = $termineLe;

        return $this;
    }

    public function setPlace(string $place): static
    {
        $this->place = mb_strtoupper((string) preg_replace('/\s+/', '', $place));

        return $this;
    }

    public function getJeton(): ?string
    {
        return $this->jeton;
    }

    /** @return Collection<int, PhotoClient> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    /** @return Collection<int, NoteTicket> */
    public function getNotes(): Collection
    {
        return $this->notes;
    }

    /** @return Collection<int, EvenementTicket> */
    public function getEvenements(): Collection
    {
        return $this->evenements;
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    public function getStatutLibelle(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function getMotifStandbyLibelle(): string
    {
        return self::MOTIFS_STANDBY[$this->motifStandby] ?? (string) $this->motifStandby;
    }

    public function getClient(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /** @return list<string> */
    public static function codesTypes(): array
    {
        return array_keys(self::TYPES);
    }
}
