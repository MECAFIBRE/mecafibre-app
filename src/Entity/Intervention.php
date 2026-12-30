<?php

namespace App\Entity;

use App\Repository\InterventionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Travail fait sur un navire, validé par l'admin. Il peut venir d'un ticket terminé ou d'une saisie directe. */
#[ORM\Entity(repositoryClass: InterventionRepository::class)]
#[ORM\Index(name: 'idx_intervention_jour', fields: ['jour'])]
class Intervention
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Navire $navire;

    /** Un ticket donne une seule intervention : le navire ne la montre donc qu'une fois. */
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Ticket $ticket = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: "Indiquez la date de l'intervention.")]
    #[Assert\LessThanOrEqual('today', message: "La date de l'intervention est dans le futur.")]
    private ?\DateTimeImmutable $jour = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank(message: 'Choisissez un type de travaux.')]
    #[Assert\Choice(callback: [Ticket::class, 'codesTypes'], message: 'Choisissez un type de travaux.')]
    private ?string $type = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Décrivez le travail fait.')]
    private ?string $description = null;

    /** @var Collection<int, Intervenant> */
    #[ORM\ManyToMany(targetEntity: Intervenant::class)]
    private Collection $intervenants;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 1000000, notInRangeMessage: 'Vérifiez les heures du moteur.')]
    private ?int $heuresMoteur = null;

    /** Temps passé en minutes. Vide quand un ticket existe : c'est alors le temps du ticket qui compte. */
    #[ORM\Column(nullable: true)]
    private ?int $minutes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $pieces = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $aPrevoir = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $prevuFait = false;

    /** Numéro de devis ou de facture. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $reference = null;

    /** Auteur et date de la version actuelle. Les versions d'avant sont dans $versions. */
    #[ORM\Column(length: 120)]
    private string $auteur = '';

    #[ORM\Column]
    private \DateTimeImmutable $enregistreeLe;

    /** @var Collection<int, PhotoIntervention> */
    #[ORM\OneToMany(targetEntity: PhotoIntervention::class, mappedBy: 'intervention', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $photos;

    /** @var Collection<int, VersionIntervention> */
    #[ORM\OneToMany(targetEntity: VersionIntervention::class, mappedBy: 'intervention', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'DESC'])]
    private Collection $versions;

    public function __construct(Navire $navire, ?Ticket $ticket = null)
    {
        $this->navire = $navire;
        $this->ticket = $ticket;
        $this->enregistreeLe = new \DateTimeImmutable();
        $this->intervenants = new ArrayCollection();
        $this->photos = new ArrayCollection();
        $this->versions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNavire(): Navire
    {
        return $this->navire;
    }

    public function setNavire(Navire $navire): static
    {
        $this->navire = $navire;

        return $this;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    /** Le ticket va être supprimé : l'intervention garde son temps passé. */
    public function detacherDuTicket(): static
    {
        $this->minutes = $this->getMinutes();
        $this->ticket = null;

        return $this;
    }

    public function getMinutes(): ?int
    {
        return $this->ticket?->getDureeReelle() ?? $this->minutes;
    }

    public function setMinutes(?int $minutes): static
    {
        $this->minutes = $minutes;

        return $this;
    }

    public function getJour(): ?\DateTimeImmutable
    {
        return $this->jour;
    }

    public function setJour(?\DateTimeImmutable $jour): static
    {
        $this->jour = $jour;

        return $this;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getHeuresMoteur(): ?int
    {
        return $this->heuresMoteur;
    }

    public function setHeuresMoteur(?int $heuresMoteur): static
    {
        $this->heuresMoteur = $heuresMoteur;

        return $this;
    }

    public function getPieces(): ?string
    {
        return $this->pieces;
    }

    public function setPieces(?string $pieces): static
    {
        $this->pieces = $pieces;

        return $this;
    }

    public function getAPrevoir(): ?string
    {
        return $this->aPrevoir;
    }

    public function setAPrevoir(?string $aPrevoir): static
    {
        $this->aPrevoir = $aPrevoir;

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

    public function getTypeLibelle(): string
    {
        return Ticket::TYPES[$this->type ?? ''] ?? (string) $this->type;
    }

    public function isPrevuFait(): bool
    {
        return $this->prevuFait;
    }

    public function setPrevuFait(bool $prevuFait): static
    {
        $this->prevuFait = $prevuFait;

        return $this;
    }

    public function getAuteur(): string
    {
        return $this->auteur;
    }

    public function getEnregistreeLe(): \DateTimeImmutable
    {
        return $this->enregistreeLe;
    }

    public function signer(string $auteur, \DateTimeImmutable $le): static
    {
        $this->auteur = $auteur;
        $this->enregistreeLe = $le;

        return $this;
    }

    /** @return Collection<int, Intervenant> */
    public function getIntervenants(): Collection
    {
        return $this->intervenants;
    }

    public function addIntervenant(Intervenant $intervenant): static
    {
        if (!$this->intervenants->contains($intervenant)) {
            $this->intervenants->add($intervenant);
        }

        return $this;
    }

    public function removeIntervenant(Intervenant $intervenant): static
    {
        $this->intervenants->removeElement($intervenant);

        return $this;
    }

    /** @return Collection<int, PhotoIntervention> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    /** @return Collection<int, VersionIntervention> */
    public function getVersions(): Collection
    {
        return $this->versions;
    }
}
