<?php

namespace App\Entity;

use App\Repository\ManutentionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Séjour d'un bateau à terre : sa mise à terre, puis sa mise à flot. L'une des deux dates peut manquer. */
#[ORM\Entity(repositoryClass: ManutentionRepository::class)]
class Manutention
{
    public const TERRE = 'terre';
    public const FLOT = 'flot';

    public const MOUVEMENTS = [
        self::TERRE => 'Mise à terre',
        self::FLOT => 'Mise à flot',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    private ?Navire $navire = null;

    /** Pour un bateau sans fiche navire. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $bateauNom = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $miseATerre = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $miseAFlot = null;

    /** Cale, port, grue ou entreprise de levage. */
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $lieu = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[Assert\Callback]
    public function verifier(ExecutionContextInterface $contexte): void
    {
        if (null === $this->navire && null === $this->bateauNom) {
            $contexte->buildViolation('Choisissez un bateau enregistré, ou écrivez son nom.')->atPath('bateauNom')->addViolation();
        }

        if (null === $this->miseATerre && null === $this->miseAFlot) {
            $contexte->buildViolation('Indiquez au moins une date.')->atPath('miseATerre')->addViolation();
        }

        if (!$this->datesEnOrdre()) {
            $contexte->buildViolation('La mise à flot doit être après la mise à terre.')->atPath('miseAFlot')->addViolation();
        }
    }

    public function datesEnOrdre(): bool
    {
        return null === $this->miseATerre || null === $this->miseAFlot || $this->miseAFlot > $this->miseATerre;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBateau(): string
    {
        return (string) ($this->navire?->getNom() ?? $this->bateauNom);
    }

    public function getNavire(): ?Navire
    {
        return $this->navire;
    }

    public function setNavire(?Navire $navire): static
    {
        $this->navire = $navire;

        return $this;
    }

    public function getBateauNom(): ?string
    {
        return $this->bateauNom;
    }

    public function setBateauNom(?string $bateauNom): static
    {
        $this->bateauNom = $bateauNom;

        return $this;
    }

    public function getMiseATerre(): ?\DateTimeImmutable
    {
        return $this->miseATerre;
    }

    public function setMiseATerre(?\DateTimeImmutable $le): static
    {
        $this->miseATerre = $le;

        return $this;
    }

    public function getMiseAFlot(): ?\DateTimeImmutable
    {
        return $this->miseAFlot;
    }

    public function setMiseAFlot(?\DateTimeImmutable $le): static
    {
        $this->miseAFlot = $le;

        return $this;
    }

    public function getDate(string $mouvement): ?\DateTimeImmutable
    {
        return self::TERRE === $mouvement ? $this->miseATerre : $this->miseAFlot;
    }

    public function setDate(string $mouvement, \DateTimeImmutable $le): static
    {
        return self::TERRE === $mouvement ? $this->setMiseATerre($le) : $this->setMiseAFlot($le);
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }

    public function setLieu(?string $lieu): static
    {
        $this->lieu = $lieu;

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
}
