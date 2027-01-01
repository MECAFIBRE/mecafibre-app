<?php

namespace App\Entity;

use App\Repository\IntervenantRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: IntervenantRepository::class)]
class Intervenant
{
    public const TYPE_SALARIE = 'salarie';
    public const TYPE_PRESTATAIRE = 'prestataire';

    public const TYPES = [
        self::TYPE_SALARIE => 'Salarié',
        self::TYPE_PRESTATAIRE => 'Prestataire',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Indiquez un prénom.')]
    private ?string $prenom = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(callback: 'codesTypes')]
    private string $type = self::TYPE_SALARIE;

    /** @var list<string> Codes de Ticket::TYPES. */
    #[ORM\Column]
    private array $specialites = [];

    /** Couleur de sa case sur la tablette de l'atelier. */
    #[ORM\Column(length: 7)]
    #[Assert\Regex(pattern: '/^#[0-9a-f]{6}$/i', message: 'Choisissez une couleur.')]
    private string $couleur = '#14407f';

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column]
    private bool $actif = true;

    /** Code personnel du pointage, haché : il n'est jamais lisible, même dans la base. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $codePointage = null;

    /** Horaire hebdomadaire du contrat, en minutes. 35 h par défaut. */
    #[ORM\Column(options: ['default' => 2100])]
    private int $minutesContrat = 2100;

    /** Date du solde de congés saisi par un responsable. Les jours s'ajoutent à partir de là. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $congesDepuis = null;

    /** Jours restants des périodes terminées, à cette date (« N-1 » sur la fiche de paie). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: -60, max: 120)]
    private float $congesPrecedents = 0;

    /** Jours déjà acquis dans la période en cours, à cette date (« N » sur la fiche de paie). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 60)]
    private float $congesEnCours = 0;

    /** Jours pris depuis cette date sans avoir été saisis comme absences, avant l'arrivée du logiciel par exemple. */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 1500)]
    private float $congesDejaPris = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function estSalarie(): bool
    {
        return self::TYPE_SALARIE === $this->type;
    }

    /** Seuls les salariés pointent : les prestataires gardent leur fonctionnement actuel. */
    public function peutPointer(): bool
    {
        return $this->actif && $this->estSalarie() && null !== $this->codePointage;
    }

    public function getCodePointage(): ?string
    {
        return $this->codePointage;
    }

    /** @param string|null $hache Code déjà haché par le service qui gère les codes */
    public function setCodePointage(?string $hache): static
    {
        $this->codePointage = $hache;

        return $this;
    }

    public function getMinutesContrat(): int
    {
        return $this->minutesContrat;
    }

    public function setMinutesContrat(int $minutesContrat): static
    {
        $this->minutesContrat = $minutesContrat;

        return $this;
    }

    public function getHeuresContrat(): float
    {
        return round($this->minutesContrat / 60, 2);
    }

    public function getCongesDepuis(): ?\DateTimeImmutable
    {
        return $this->congesDepuis;
    }

    public function setCongesDepuis(?\DateTimeImmutable $congesDepuis): static
    {
        $this->congesDepuis = $congesDepuis?->setTime(0, 0);

        return $this;
    }

    public function getCongesPrecedents(): float
    {
        return $this->congesPrecedents;
    }

    public function setCongesPrecedents(?float $jours): static
    {
        $this->congesPrecedents = $jours ?? 0;

        return $this;
    }

    public function getCongesEnCours(): float
    {
        return $this->congesEnCours;
    }

    public function setCongesEnCours(?float $jours): static
    {
        $this->congesEnCours = $jours ?? 0;

        return $this;
    }

    public function getCongesDejaPris(): float
    {
        return $this->congesDejaPris;
    }

    public function setCongesDejaPris(?float $jours): static
    {
        $this->congesDejaPris = $jours ?? 0;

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

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSpecialites(): array
    {
        return $this->specialites;
    }

    public function getCouleur(): string
    {
        return $this->couleur;
    }

    public function setCouleur(string $couleur): static
    {
        $this->couleur = $couleur;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /** @param list<string> $specialites */
    public function setSpecialites(array $specialites): static
    {
        $this->specialites = array_values($specialites);

        return $this;
    }

    public function sOccupeDe(?string $type): bool
    {
        return \in_array($type, $this->specialites, true);
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** « JL » pour Jean-Luc, « Sy » pour Sylvain : deux prénoms de même initiale restent distincts. */
    public function getInitiales(): string
    {
        $morceaux = preg_split('/[\s-]+/', trim((string) $this->prenom)) ?: [];

        return \count($morceaux) > 1
            ? mb_strtoupper(mb_substr($morceaux[0], 0, 1).mb_substr($morceaux[1], 0, 1))
            : mb_convert_case(mb_substr($morceaux[0], 0, 2), \MB_CASE_TITLE);
    }

    /** @return list<string> */
    public static function codesTypes(): array
    {
        return array_keys(self::TYPES);
    }
}
