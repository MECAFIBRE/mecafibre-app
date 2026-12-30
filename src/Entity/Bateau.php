<?php

namespace App\Entity;

use App\Repository\BateauRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BateauRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Bateau
{
    public const TYPES = ['Pêche-promenade', 'Semi-rigide', 'Voilier', 'Open', 'Vedette', 'Jet-ski'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le nom du bateau est obligatoire.')]
    private ?string $nom = null;

    #[ORM\Column(length: 200, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Choisissez un type de bateau.')]
    private ?string $type = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $annee = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $longueur = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $moteur = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Indiquez le port où se trouve le bateau.')]
    private ?string $port = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Indiquez un prix.')]
    #[Assert\PositiveOrZero(message: 'Le prix ne peut pas être négatif.')]
    private ?int $prix = null;

    #[ORM\Column]
    private bool $vendu = false;

    #[ORM\Column]
    private bool $publie = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $travaux = null;

    /** @var array<int, array{cle: string, valeur: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $caracteristiques = [];

    /** @var Collection<int, PhotoBateau> */
    #[ORM\OneToMany(targetEntity: PhotoBateau::class, mappedBy: 'bateau', cascade: ['persist', 'remove'], orphanRemoval: true)]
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

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAnnee(): ?string
    {
        return $this->annee;
    }

    public function setAnnee(?string $annee): static
    {
        $this->annee = $annee;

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

    public function getMoteur(): ?string
    {
        return $this->moteur;
    }

    public function setMoteur(?string $moteur): static
    {
        $this->moteur = $moteur;

        return $this;
    }

    public function getPort(): ?string
    {
        return $this->port;
    }

    public function setPort(string $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function getPrix(): ?int
    {
        return $this->prix;
    }

    public function setPrix(int $prix): static
    {
        $this->prix = $prix;

        return $this;
    }

    public function isVendu(): bool
    {
        return $this->vendu;
    }

    public function setVendu(bool $vendu): static
    {
        $this->vendu = $vendu;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** @return string[] Paragraphes de description, séparés par des lignes vides. */
    public function getParagraphesDescription(): array
    {
        return $this->decouperEnBlocs($this->description, "/\n\s*\n/");
    }

    public function getTravaux(): ?string
    {
        return $this->travaux;
    }

    public function setTravaux(?string $travaux): static
    {
        $this->travaux = $travaux;

        return $this;
    }

    /** @return string[] Une ligne saisie = un travail réalisé. */
    public function getListeTravaux(): array
    {
        // Beaucoup tapent la liste avec des tirets : la page en dessine déjà une
        return array_values(array_filter(preg_replace('/^[-–•*]\s*/u', '', $this->decouperEnBlocs($this->travaux, "/\n/"))));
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

    /** @return Collection<int, PhotoBateau> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(PhotoBateau $photo): static
    {
        if (!$this->photos->contains($photo)) {
            $this->photos->add($photo);
            $photo->setBateau($this);
        }

        return $this;
    }

    public function removePhoto(PhotoBateau $photo): static
    {
        if ($this->photos->removeElement($photo) && $photo->getBateau() === $this) {
            $photo->setBateau(null);
        }

        return $this;
    }

    public function getPhotoPrincipale(): ?PhotoBateau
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

    /** @return string[] */
    private function decouperEnBlocs(?string $texte, string $separateur): array
    {
        if (null === $texte || '' === trim($texte)) {
            return [];
        }

        $blocs = preg_split($separateur, trim($texte)) ?: [];

        return array_values(array_filter(array_map('trim', $blocs), static fn (string $b) => '' !== $b));
    }
}
