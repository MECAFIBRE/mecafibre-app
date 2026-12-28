<?php

namespace App\Entity;

use App\Repository\ArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Article
{
    public const CATEGORIES = [
        'Retour de chantier',
        "Conseil d'entretien",
        'Atelier',
        'Vie de l\'entreprise',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    private ?string $titre = null;

    #[ORM\Column(length: 220, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Choisissez une catégorie.')]
    private ?string $categorie = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Rédigez un court extrait, affiché dans la liste des actualités.')]
    private ?string $extrait = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: "Le contenu de l'article est obligatoire.")]
    private ?string $contenu = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photo = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Indiquez une date de publication.')]
    private ?\DateTimeImmutable $datePublication = null;

    #[ORM\Column]
    private bool $publie = true;

    #[ORM\Column]
    private ?\DateTimeImmutable $creeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $modifieLe = null;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
        $this->datePublication = new \DateTimeImmutable();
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

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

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

    public function getCategorie(): ?string
    {
        return $this->categorie;
    }

    public function setCategorie(string $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    public function getExtrait(): ?string
    {
        return $this->extrait;
    }

    public function setExtrait(string $extrait): static
    {
        $this->extrait = $extrait;

        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): static
    {
        $this->contenu = str_replace("\r\n", "\n", $contenu);

        return $this;
    }

    /** @return string[] Paragraphes du contenu, séparés par des lignes vides. */
    public function getParagraphes(): array
    {
        $blocs = preg_split("/\n\s*\n/", trim((string) $this->contenu)) ?: [];

        return array_values(array_filter(array_map('trim', $blocs), static fn (string $b) => '' !== $b));
    }

    /**
     * Contenu découpé pour l'affichage : « ## » ouvre un intertitre, « - » une ligne de liste.
     *
     * @return list<array{type: 'titre'|'liste'|'texte', texte: string, lignes: list<string>}>
     */
    public function getBlocs(): array
    {
        return array_map(static function (string $bloc): array {
            $lignes = array_map('trim', explode("\n", $bloc));

            if (str_starts_with($bloc, '## ')) {
                return ['type' => 'titre', 'texte' => trim(substr($bloc, 3)), 'lignes' => []];
            }

            if (array_all($lignes, static fn (string $ligne) => str_starts_with($ligne, '- '))) {
                return ['type' => 'liste', 'texte' => '', 'lignes' => array_map(static fn (string $ligne) => substr($ligne, 2), $lignes)];
            }

            return ['type' => 'texte', 'texte' => $bloc, 'lignes' => []];
        }, $this->getParagraphes());
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    public function getDatePublication(): ?\DateTimeImmutable
    {
        return $this->datePublication;
    }

    public function setDatePublication(\DateTimeImmutable $datePublication): static
    {
        $this->datePublication = $datePublication;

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

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getModifieLe(): ?\DateTimeImmutable
    {
        return $this->modifieLe;
    }
}
