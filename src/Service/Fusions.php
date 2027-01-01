<?php

namespace App\Service;

use App\Entity\Intervention;
use App\Entity\Manutention;
use App\Entity\MoteurNavire;
use App\Entity\Navire;
use App\Entity\PhotoNavire;
use App\Entity\ProprieteNavire;
use App\Entity\RappelEntretien;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Réunit deux fiches du même navire. Ce qui n'est pas retenu est recopié dans les notes internes. */
class Fusions
{
    private const CHAMPS = [
        'nom' => 'Nom du bateau', 'immatriculation' => 'Immatriculation', 'type' => 'Type', 'constructeur' => 'Constructeur', 'modele' => 'Modèle',
        'annee' => 'Année', 'longueur' => 'Longueur', 'largeur' => 'Largeur', 'tirantEau' => "Tirant d'eau", 'poids' => 'Poids',
        'port' => 'Port', 'ponton' => 'Ponton', 'place' => 'Place', 'situation' => 'Situation', 'crochet' => 'Numéro de crochet',
    ];

    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock)
    {
    }

    /** @return list<array{code: string, libelle: string, garde: string, autre: string}> Champs remplis différemment. Une valeur vide laisse la place à l'autre */
    public function differences(Navire $garde, Navire $autre): array
    {
        $differences = [];

        foreach ($this->libelles() as $code => $libelle) {
            $a = $this->affichee($garde, $code);
            $b = $this->affichee($autre, $code);

            if ($a !== $b) {
                $differences[] = ['code' => $code, 'libelle' => $libelle, 'garde' => $a, 'autre' => $b];
            }
        }

        return $differences;
    }

    /** @return array{tickets: int, interventions: int, photos: int, moteurs: int} Ce qui passera d'une fiche à l'autre */
    public function contenu(Navire $navire): array
    {
        return [
            'tickets' => $this->em->getRepository(Ticket::class)->count(['navire' => $navire]),
            'interventions' => $this->em->getRepository(Intervention::class)->count(['navire' => $navire]),
            'photos' => \count($navire->getPhotos()),
            'moteurs' => \count($navire->getMoteurs()),
        ];
    }

    /** @param list<string> $deLAutre Codes des champs pour lesquels la valeur de la fiche supprimée est choisie */
    public function fusionner(Navire $garde, Navire $autre, array $deLAutre): void
    {
        $this->em->wrapInTransaction(function () use ($garde, $autre, $deLAutre): void {
            $perdues = [];

            foreach ($this->differences($garde, $autre) as $champ) {
                $prendre = '' === $champ['garde'] || ('' !== $champ['autre'] && \in_array($champ['code'], $deLAutre, true));
                $perdue = $prendre ? $champ['garde'] : $champ['autre'];

                if ($prendre) {
                    $this->copier($garde, $autre, $champ['code']);
                }

                if ('' !== $perdue) {
                    $perdues[] = $champ['libelle'].' : '.$perdue;
                }
            }

            $trace = \sprintf('Fusion du %s avec la fiche « %s ».', $this->clock->now()->format('d/m/Y'), $autre->getNom());
            $trace .= $perdues ? ' Valeurs non retenues : '.implode(' ; ', $perdues).'.' : '';
            $garde->setNotes(implode("\n\n", array_filter([$garde->getNotes(), $autre->getNotes(), $trace])))
                ->setClesAtelier($garde->isClesAtelier() || $autre->isClesAtelier())
                ->verifier();
            $this->em->flush();

            $this->deplacer($garde, $autre);
        });
    }

    private function deplacer(Navire $garde, Navire $autre): void
    {
        $actuels = $garde->getProprietaires();
        $doublons = $autre->getProprietes()->filter(static fn (ProprieteNavire $p) => $p->estActuelle() && \in_array($p->getProprietaire(), $actuels, true));

        foreach ($doublons as $doublon) {
            $autre->getProprietes()->removeElement($doublon);
        }

        $this->em->flush();
        $parametres = ['garde' => $garde->getId(), 'autre' => $autre->getId()];
        // Requêtes directes : retirer une photo ou un moteur de sa collection le supprimerait (orphanRemoval)
        $this->em->createQuery(\sprintf('UPDATE %s p SET p.position = p.position + :decalage WHERE p.navire = :autre', PhotoNavire::class))
            ->execute(['decalage' => \count($garde->getPhotos()), 'autre' => $autre->getId()]);

        foreach ([Ticket::class, Intervention::class, PhotoNavire::class, MoteurNavire::class, ProprieteNavire::class, RappelEntretien::class, Manutention::class] as $classe) {
            $this->em->createQuery("UPDATE $classe x SET x.navire = :garde WHERE x.navire = :autre")->execute($parametres);
        }

        // La mémoire de Doctrine montre encore l'ancien rangement : la fiche vidée est relue avant d'être supprimée
        $this->em->clear();
        $this->em->remove($this->em->find(Navire::class, $parametres['autre']));
        $this->em->flush();
    }

    /** @return array<string, string> */
    private function libelles(): array
    {
        $references = [];

        foreach (Navire::REFERENCES as $code => $libelle) {
            $references["ref_$code"] = $libelle;
        }

        return self::CHAMPS + $references;
    }

    private function affichee(Navire $navire, string $code): string
    {
        return (string) match (true) {
            str_starts_with($code, 'ref_') => $navire->getReferences()[substr($code, 4)] ?? '',
            'type' === $code => $navire->getTypeLibelle(),
            'situation' === $code => $navire->getSituationLibelle(),
            default => $navire->{'get'.ucfirst($code)}(),
        };
    }

    private function copier(Navire $garde, Navire $autre, string $code): void
    {
        if (str_starts_with($code, 'ref_')) {
            $garde->setReferences([substr($code, 4) => $autre->getReferences()[substr($code, 4)] ?? null] + $garde->getReferences());

            return;
        }

        $garde->{'set'.ucfirst($code)}($autre->{'get'.ucfirst($code)}());
    }
}
