<?php

namespace App\Entity;

use App\Repository\NavireRepository;
use App\Service\Normalisation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Bateau suivi par l'atelier. Les annonces de vente du site sont dans App\Entity\Bateau. */
#[ORM\Entity(repositoryClass: NavireRepository::class)]
#[ORM\Index(name: 'idx_navire_nom_compare', fields: ['nomCompare'])]
#[ORM\Index(name: 'idx_navire_immatriculation_comparee', fields: ['immatriculationComparee'])]
class Navire
{
    public const TYPES = [
        'voilier' => 'Voilier',
        'moteur' => 'Bateau à moteur',
        'semi_rigide' => 'Semi-rigide',
        'peche' => 'Pêche professionnelle',
        'autre' => 'Autre',
    ];

    public const SITUATIONS = [
        'a_flot' => 'À flot',
        'a_sec' => 'À sec',
        'en_travaux' => 'En travaux',
        'a_vendre' => 'À vendre',
        'parti' => 'Parti',
    ];

    public const REFERENCES = [
        'filtres' => 'Filtres',
        'huile' => 'Huile et quantité',
        'courroies' => 'Courroies',
        'turbine' => 'Turbine',
        'anodes' => 'Anodes',
        'helice' => 'Hélice',
        'batteries' => 'Batteries',
        'antifouling' => 'Antifouling',
    ];

    public const ORIGINE_MANUELLE = 'manuelle';
    public const ORIGINE_TICKET = 'ticket';
    public const ORIGINE_IMPORT = 'import';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez le nom du bateau.')]
    #[Assert\Length(max: 80)]
    private ?string $nom = null;

    /** Forme comparable du nom, voir Normalisation. */
    #[ORM\Column(length: 120)]
    private string $nomCompare = '';

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $immatriculation = null;

    #[ORM\Column(length: 60)]
    private string $immatriculationComparee = '';

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1850, max: 2100, notInRangeMessage: "Vérifiez l'année du bateau.")]
    private ?int $annee = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $constructeur = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $modele = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $longueur = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $largeur = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $tirantEau = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $poids = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $port = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $ponton = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $place = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $situation = null;

    /** @var array<string, ?string> Voir REFERENCES */
    #[ORM\Column(name: 'references_utiles', type: Types::JSON)]
    private array $references = [];

    #[ORM\Column]
    private bool $clesAtelier = false;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $crochet = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(length: 20)]
    private string $origine = self::ORIGINE_MANUELLE;

    /** Numéro du ticket qui a créé la fiche. Sans clé étrangère : le ticket peut être supprimé. */
    #[ORM\Column(nullable: true)]
    private ?int $ticketOrigine = null;

    /** Fiche créée par un ticket et pas encore relue par l'admin. */
    #[ORM\Column(options: ['default' => false])]
    private bool $aVerifier = false;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(length: 120)]
    private string $creePar = '';

    /** @var Collection<int, ProprieteNavire> */
    #[ORM\OneToMany(targetEntity: ProprieteNavire::class, mappedBy: 'navire', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $proprietes;

    /** @var Collection<int, MoteurNavire> */
    #[ORM\OneToMany(targetEntity: MoteurNavire::class, mappedBy: 'navire', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $moteurs;

    /** @var Collection<int, PhotoNavire> */
    #[ORM\OneToMany(targetEntity: PhotoNavire::class, mappedBy: 'navire', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $photos;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
        $this->proprietes = new ArrayCollection();
        $this->moteurs = new ArrayCollection();
        $this->photos = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        $this->nomCompare = Normalisation::texte($nom);

        return $this;
    }

    public function getNomCompare(): string
    {
        return $this->nomCompare;
    }

    public function getImmatriculation(): ?string
    {
        return $this->immatriculation;
    }

    public function setImmatriculation(?string $immatriculation): static
    {
        $this->immatriculation = $immatriculation;
        $this->immatriculationComparee = Normalisation::texte($immatriculation);

        return $this;
    }

    public function getImmatriculationComparee(): string
    {
        return $this->immatriculationComparee;
    }

    public function getTypeLibelle(): ?string
    {
        return self::TYPES[$this->type ?? ''] ?? null;
    }

    public function getSituationLibelle(): ?string
    {
        return self::SITUATIONS[$this->situation ?? ''] ?? null;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAnnee(): ?int
    {
        return $this->annee;
    }

    public function setAnnee(?int $annee): static
    {
        $this->annee = $annee;

        return $this;
    }

    public function getConstructeur(): ?string
    {
        return $this->constructeur;
    }

    public function setConstructeur(?string $constructeur): static
    {
        $this->constructeur = $constructeur;

        return $this;
    }

    public function getModele(): ?string
    {
        return $this->modele;
    }

    public function setModele(?string $modele): static
    {
        $this->modele = $modele;

        return $this;
    }

    public function getLongueur(): ?string
    {
        return $this->longueur;
    }

    public function setLongueur(?string $longueur): static
    {
        $this->longueur = $longueur;

        return $this;
    }

    public function getLargeur(): ?string
    {
        return $this->largeur;
    }

    public function setLargeur(?string $largeur): static
    {
        $this->largeur = $largeur;

        return $this;
    }

    public function getTirantEau(): ?string
    {
        return $this->tirantEau;
    }

    public function setTirantEau(?string $tirantEau): static
    {
        $this->tirantEau = $tirantEau;

        return $this;
    }

    public function getPoids(): ?string
    {
        return $this->poids;
    }

    public function setPoids(?string $poids): static
    {
        $this->poids = $poids;

        return $this;
    }

    public function getPort(): ?string
    {
        return $this->port;
    }

    public function setPort(?string $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function getPonton(): ?string
    {
        return $this->ponton;
    }

    public function setPonton(?string $ponton): static
    {
        $this->ponton = $ponton;

        return $this;
    }

    public function getPlace(): ?string
    {
        return $this->place;
    }

    public function setPlace(?string $place): static
    {
        $this->place = $place;

        return $this;
    }

    public function getSituation(): ?string
    {
        return $this->situation;
    }

    public function setSituation(?string $situation): static
    {
        $this->situation = $situation;

        return $this;
    }

    public function getCrochet(): ?string
    {
        return $this->crochet;
    }

    public function setCrochet(?string $crochet): static
    {
        $this->crochet = $crochet;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getCreePar(): string
    {
        return $this->creePar;
    }

    public function setCreePar(string $creePar): static
    {
        $this->creePar = $creePar;

        return $this;
    }

    public function isClesAtelier(): bool
    {
        return $this->clesAtelier;
    }

    public function setClesAtelier(bool $clesAtelier): static
    {
        $this->clesAtelier = $clesAtelier;

        return $this;
    }

    /** @return array<string, ?string> */
    public function getReferences(): array
    {
        return $this->references;
    }

    /** @param array<string, ?string> $references */
    public function setReferences(array $references): static
    {
        $this->references = array_filter($references, static fn (?string $valeur) => null !== $valeur && '' !== $valeur);

        return $this;
    }

    public function getOrigine(): string
    {
        return $this->origine;
    }

    public function venuDUnImport(): static
    {
        $this->origine = self::ORIGINE_IMPORT;

        return $this;
    }

    public function getTicketOrigine(): ?int
    {
        return $this->ticketOrigine;
    }

    public function venuDuTicket(int $numero): static
    {
        $this->origine = self::ORIGINE_TICKET;
        $this->ticketOrigine = $numero;
        $this->aVerifier = true;

        return $this;
    }

    public function isAVerifier(): bool
    {
        return $this->aVerifier;
    }

    /** L'admin a relu la fiche : ses propriétaires sont relus avec elle. */
    public function verifier(): void
    {
        $this->aVerifier = false;

        foreach ($this->getProprietaires() as $proprietaire) {
            $proprietaire->setAVerifier(false);
        }
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    /** @return Collection<int, ProprieteNavire> */
    public function getProprietes(): Collection
    {
        return $this->proprietes;
    }

    /** @return list<Proprietaire> Propriétaires actuels */
    public function getProprietaires(): array
    {
        $actuelles = $this->proprietes->filter(static fn (ProprieteNavire $propriete) => $propriete->estActuelle());

        return array_values($actuelles->map(static fn (ProprieteNavire $propriete) => $propriete->getProprietaire())->toArray());
    }

    public function ajouterProprietaire(Proprietaire $proprietaire, ?\DateTimeImmutable $depuis = null): static
    {
        if (!\in_array($proprietaire, $this->getProprietaires(), true)) {
            $this->proprietes->add(new ProprieteNavire($this, $proprietaire, $depuis));
        }

        return $this;
    }

    /** @return Collection<int, MoteurNavire> */
    public function getMoteurs(): Collection
    {
        return $this->moteurs;
    }

    public function addMoteur(MoteurNavire $moteur): static
    {
        if (!$this->moteurs->contains($moteur)) {
            $this->moteurs->add($moteur);
            $moteur->setNavire($this);
        }

        return $this;
    }

    public function removeMoteur(MoteurNavire $moteur): static
    {
        $this->moteurs->removeElement($moteur);

        return $this;
    }

    /** @return Collection<int, PhotoNavire> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function getPhotoPrincipale(): ?PhotoNavire
    {
        return $this->photos->first() ?: null;
    }
}
