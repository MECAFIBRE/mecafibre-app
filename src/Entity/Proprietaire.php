<?php

namespace App\Entity;

use App\Repository\ProprietaireRepository;
use App\Service\Normalisation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Propriétaire d'un ou plusieurs navires : une personne ou une société. */
#[ORM\Entity(repositoryClass: ProprietaireRepository::class)]
class Proprietaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Indiquez le nom du propriétaire ou de la société.')]
    #[Assert\Length(max: 160)]
    private ?string $nom = null;

    /** Forme comparable du nom, voir Normalisation. */
    #[ORM\Column(length: 200)]
    private string $nomCompare = '';

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $telephone = null;

    #[ORM\Column(length: 40)]
    private string $telephoneCompare = '';

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    /** Créé par un ticket et pas encore relu par l'admin. */
    #[ORM\Column(options: ['default' => false])]
    private bool $aVerifier = false;

    /** Date d'effacement des coordonnées, voir App\Service\AnciensProprietaires. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $effaceLe = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    /** @var Collection<int, ProprieteNavire> */
    #[ORM\OneToMany(targetEntity: ProprieteNavire::class, mappedBy: 'proprietaire')]
    private Collection $proprietes;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
        $this->proprietes = new ArrayCollection();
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

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;
        $this->telephoneCompare = Normalisation::telephone($telephone);

        return $this;
    }

    public function getTelephoneCompare(): string
    {
        return $this->telephoneCompare;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = null === $email ? null : Normalisation::email($email);

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse;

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

    public function isAVerifier(): bool
    {
        return $this->aVerifier;
    }

    public function setAVerifier(bool $aVerifier): static
    {
        $this->aVerifier = $aVerifier;

        return $this;
    }

    public function getEffaceLe(): ?\DateTimeImmutable
    {
        return $this->effaceLe;
    }

    public function aDesCoordonnees(): bool
    {
        return null !== ($this->telephone ?? $this->email ?? $this->adresse ?? $this->notes);
    }

    public function effacerCoordonnees(\DateTimeImmutable $le): static
    {
        $this->setTelephone(null)->setEmail(null)->setAdresse(null)->setNotes(null);
        $this->effaceLe = $le;

        return $this;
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
}
