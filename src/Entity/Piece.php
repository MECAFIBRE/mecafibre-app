<?php

namespace App\Entity;

use App\Repository\PieceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PieceRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Piece
{
    public const CATEGORIES = [
        'Moteur hors-bord',
        'Moteur in-bord',
        'Électronique',
        'Hydraulique',
        'Accastillage',
        'Hélices et embases',
        'Consommables',
    ];

    public const ETATS = ['Neuf', 'Occasion'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le nom de la pièce est obligatoire.')]
    private ?string $nom = null;

    #[ORM\Column(length: 200, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $reference = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Choisissez une catégorie.')]
    private ?string $categorie = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: "Précisez l'état de la pièce.")]
    private ?string $etat = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero(message: 'Le prix ne peut pas être négatif.')]
    private ?int $prix = null;

    #[ORM\Column]
    private bool $disponible = true;

    #[ORM\Column]
    private bool $publie = true;

    /** @var array<int, array{cle: string, valeur: string}> */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $caracteristiques = [];

    /** @var Collection<int, PhotoPiece> */
    #[ORM\OneToMany(targetEntity: PhotoPiece::class, mappedBy: 'piece', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $photos;

    #[ORM\Column]
    private ?\DateTimeImmutable $creeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $modifieLe = null;

    public function __construct()
    {
        $this->photos = new ArrayCollection();
        $this->creeLe = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function toucherDateModification(): void
    {
        $this->modifieLe = new \DateTimeImmutable();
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

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getCategorie(): ?string
    {
        return $this->categorie;
    }

    public function setCategorie(string $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    public function getEtat(): ?string
    {
        return $this->etat;
    }

    public function setEtat(string $etat): static
    {
        $this->etat = $etat;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPrix(): ?int
    {
        return $this->prix;
    }

    public function setPrix(?int $prix): static
    {
        $this->prix = $prix;

        return $this;
    }

    public function isDisponible(): bool
    {
        return $this->disponible;
    }

    public function setDisponible(bool $disponible): static
    {
        $this->disponible = $disponible;

        return $this;
    }

    public function isPublie(): bool
    {
        return $this->publie;
    }

    public function setPublie(bool $publie): static
    {
        $this->publie = $publie;

        return $this;
    }

    /** @return array<int, array{cle: string, valeur: string}> */
    public function getCaracteristiques(): array
    {
        return $this->caracteristiques;
    }

    /** @param array<int, array{cle: string, valeur: string}> $caracteristiques */
    public function setCaracteristiques(array $caracteristiques): static
    {
        $this->caracteristiques = array_values(array_filter(
            $caracteristiques,
            static fn (array $ligne) => '' !== trim((string) ($ligne['cle'] ?? '')),
        ));

        return $this;
    }

    /** @return Collection<int, PhotoPiece> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(PhotoPiece $photo): static
    {
        if (!$this->photos->contains($photo)) {
            $this->photos->add($photo);
            $photo->setPiece($this);
        }

        return $this;
    }

    public function removePhoto(PhotoPiece $photo): static
    {
        if ($this->photos->removeElement($photo) && $photo->getPiece() === $this) {
            $photo->setPiece(null);
        }

        return $this;
    }

    public function getPhotoPrincipale(): ?PhotoPiece
    {
        return $this->photos->first() ?: null;
    }

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getModifieLe(): ?\DateTimeImmutable
    {
        return $this->modifieLe;
    }
}
