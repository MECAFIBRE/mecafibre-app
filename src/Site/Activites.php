<?php

namespace App\Site;

/** Textes des pages d'activité, repris sur l'accueil. */
final class Activites
{
    /**
     * « vue » est l'angle montré par le bateau 3D (assets/bateau.js), « type » le type de ticket proposé dans le formulaire,
     * « seo » et « description » le titre et le résumé montrés par Google, « articles » les slugs des actualités liées.
     */
    public const TOUTES = [
        'mecanique' => [
            'slug' => 'mecanique-bateau',
            'seo' => "Mécanique bateau à Hendaye : entretien, panne, remotorisation",
            'description' => "Révision, panne, remotorisation : mécanicien bateau à Hendaye pour moteurs in-bord et hors-bord de 4 à 350 ch, toutes marques. À l'atelier ou au ponton.",
            'alt' => "Courroies et poulies d'un moteur",
            'intro' => ["L'atelier entretient et répare les moteurs in-bord et hors-bord de 4 à 350 chevaux, essence et diesel, toutes marques.", "Un moteur marin souffre surtout du sel, de l'humidité et des longs mois sans tourner. Une révision régulière coûte moins cher qu'une panne en mer, et elle permet de repérer une pièce fatiguée avant qu'elle ne casse."],
            'signes' => ["Il démarre mal, cale ou broute au ralenti", "L'alarme de température sonne, ou le jet d'eau de refroidissement faiblit", "Il fume, consomme plus ou n'atteint plus son régime", "Une vibration nouvelle apparaît en marche avant"],
            'articles' => ["remotorisation", "banc-diagnostic"],
            'titre' => 'Mécanique', 'vue' => 'moteur', 'type' => 'mecanique', 'photo' => 'a-moteur',
            'resume' => 'Révision, panne ou remotorisation, in-bord et hors-bord de 4 à 350 ch.',
            'details' => ['Vidange, filtres, turbine, anodes, courroies', 'Lecture des codes et paramètres sur calculateur', "Culasse, injection, embase, inverseur, ligne d'arbre", 'Remotorisation, berceau et alignement'],
            'note' => "Diagnostic au forfait, déduit du devis si les travaux sont confiés à l'atelier.",
        ],
        'electronique' => [
            'slug' => 'electronique-marine',
            'seo' => "Électronique marine à Hendaye : traceur, pilote, VHF, batteries",
            'description' => "Pose, câblage et réglage d'électronique marine à Hendaye : traceur, sondeur, radar, AIS, VHF, pilote automatique, réseau NMEA 2000, batteries et solaire.",
            'alt' => "Traceur et instruments au poste de pilotage d'une vedette",
            'intro' => ["L'atelier pose, câble et règle l'électronique de bord : navigation, communication et production d'énergie.", "À bord, la plupart des pannes viennent du câblage : une cosse oxydée, une masse mal reprise, des appareils ajoutés au fil des ans sur le même fusible. L'atelier reprend l'installation proprement avant d'ajouter un appareil."],
            'signes' => ["Un appareil s'éteint au démarrage du moteur", "Le traceur perd sa position, ou les instruments ne se parlent plus", "Le pilote automatique fait des écarts", "Les batteries ne tiennent plus la nuit au mouillage"],
            'articles' => ["electronique-nmea"],
            'titre' => 'Électronique embarquée', 'vue' => 'elec', 'type' => 'electronique', 'photo' => 'a-elec',
            'resume' => 'Traceur, sondeur, pilote, VHF, batteries : pose, câblage et réglage.',
            'details' => ['Traceurs, sondeurs, radars, AIS et VHF', 'Pilotes automatiques, avec calibration en mer', 'Réseaux NMEA 2000 repris proprement', 'Tableaux électriques, batteries, panneaux solaires, LED'],
            'note' => 'Un schéma du câblage posé reste à bord.',
        ],
        'composite' => [
            'slug' => 'reparation-coque-polyester',
            'seo' => "Réparation de coque polyester et osmose à Hendaye",
            'description' => "Choc, fissure, délamination ou osmose : réparation de coque polyester et reprise de gelcoat à Hendaye, avec photos avant, pendant et après.",
            'alt' => "Coque en polyester calée à terre, vue de dessous",
            'intro' => ["L'atelier répare les coques, ponts et pièces en polyester et en époxy, du simple éclat de gelcoat au renfort de structure.", "Un choc visible en surface peut cacher une délamination plus large. L'atelier sonde la zone avant de chiffrer, pour que la réparation traite tout ce qui est touché."],
            'signes' => ["Des cloques apparaissent sous la ligne de flottaison", "Une fissure en étoile s'est ouverte après un choc", "Le pont s'enfonce ou craque sous le pied", "De l'eau revient dans les fonds sans cause visible"],
            'articles' => ["osmose-voilier"],
            'titre' => 'Composite', 'vue' => 'coque', 'type' => 'composite', 'photo' => 'a-coque',
            'resume' => 'Choc, fissure, osmose : réparation polyester et reprise de gelcoat.',
            'details' => ['Impacts, fissures et délaminations', 'Renforts de cloisons, bouchains et puits de dérive', "Traitement de l'osmose et cycle époxy", 'Fabrication de capots, trappes et supports'],
            'note' => 'Photos avant, pendant et après, remises avec la facture.',
        ],
        'entretien' => [
            'slug' => 'carenage-hivernage',
            'seo' => "Carénage, antifouling et hivernage de bateau à Hendaye",
            'description' => "Sortie d'eau, carénage, antifouling, hivernage et remise à l'eau de votre bateau à Hendaye. Forfait selon la longueur.",
            'alt' => "Coque d'un bateau en cours de carénage à terre",
            'intro' => ["L'atelier prend en charge le bateau de la sortie d'eau à la remise à l'eau : nettoyage, antifouling, hivernage du moteur et des circuits, essais.", "Une carène propre fait gagner de la vitesse et du carburant. La sortie d'eau est aussi le seul moment pour contrôler les anodes, l'hélice et les passe-coques."],
            'signes' => ["Le bateau perd de la vitesse au même régime", "Des algues ou des coquillages couvrent la carène", "Les anodes sont usées à plus de moitié", "Le bateau va rester plusieurs mois sans sortir"],
            'articles' => ["hivernage"],
            'titre' => 'Entretien courant', 'vue' => 'lo', 'type' => 'entretien', 'photo' => 'a-carene',
            'resume' => "Sortie d'eau, carénage, antifouling, hivernage et remise à l'eau.",
            'details' => ['Nettoyage haute pression, préparation et antifouling', 'Sablage pour reprendre tout le fond', 'Hivernage du moteur et des circuits, bâchage', "Remise à l'eau, essais et contrôle des passe-coques"],
            'note' => "Forfait selon la longueur. L'automne et le printemps se réservent tôt.",
        ],
        'hydraulique' => [
            'slug' => 'hydraulique-bateau',
            'seo' => "Hydraulique bateau à Hendaye : direction, relevage, flexibles",
            'description' => "Direction dure, fuite d'huile ou relevage bloqué : diagnostic et réparation hydraulique de bateau à Hendaye, flexibles sertis à l'atelier.",
            'alt' => "Flexibles et raccords d'un circuit hydraulique",
            'intro' => ["L'atelier répare les directions, les relevages d'embase et les plateformes hydrauliques, et sertit les flexibles sur mesure.", "Un circuit hydraulique est étanche : si le niveau baisse, il y a une fuite. Prise tôt, elle se règle souvent avec un joint ou un flexible. Plus tard, l'air et l'eau abîment la pompe et les vérins."],
            'signes' => ["La barre devient dure ou prend du jeu", "Des traces d'huile apparaissent sous la barre ou près du moteur", "L'embase redescend toute seule", "Le relevage force, ralentit ou s'arrête en route"],
            'articles' => [],
            'titre' => 'Hydraulique', 'vue' => 'hydro', 'type' => 'hydraulique', 'photo' => 'a-hydro',
            'resume' => 'Direction dure, fuite, relevage bloqué : diagnostic et remise en pression.',
            'details' => ['Recherche de fuite, purge et remplacement du fluide', 'Vérins, joints et flexibles sertis sur mesure', 'Directions assistées et pompes', "Relevage d'embase et de plateformes"],
            'note' => "Les flexibles sont faits à l'atelier, sans attendre une commande.",
        ],
        'equipement' => [
            'slug' => 'pose-equipement-bateau',
            'seo' => "Pose d'équipement de bateau à Hendaye : porte-cannes, guindeau",
            'description' => "Pose d'équipement sur bateau à Hendaye : porte-cannes, guindeau électrique, accastillage, échelle, taud. Perçage, renfort et étanchéité soignés.",
            'alt' => "Technicien posant un moteur hors-bord sur un tableau arrière",
            'intro' => ["L'atelier installe les équipements que vous ajoutez à votre bateau : porte-cannes, guindeau électrique, accastillage de pont, échelle de bain, taud ou support d'antenne.", "Un équipement bien posé tient sans bouger et ne fait pas entrer l'eau. Chaque perçage dans un pont en sandwich demande un renfort et une étanchéité soignés, sinon l'humidité gagne le cœur du stratifié et la réparation coûte bien plus cher que la pose."],
            'signes' => ["Vous avez acheté un équipement et préférez une pose garantie", "Un accessoire posé avant vous a pris du jeu ou prend l'eau", "Vous voulez armer le bateau pour la pêche", "Il vous faut un guindeau, et donc une alimentation dimensionnée"],
            'articles' => [],
            'titre' => "Pose d'équipement", 'vue' => 'equipement', 'type' => 'autre', 'photo' => 'a-equipement',
            'resume' => "Porte-cannes, guindeau électrique, accastillage : pose et étanchéité.",
            'details' => ['Porte-cannes et platines de pêche sur plats-bords', "Guindeau électrique, alimentation et coupe-circuit", 'Accastillage de pont, échelles, taquets, davier', "Renfort du support et étanchéité de chaque perçage"],
            'note' => "L'équipement peut être fourni par l'atelier ou par vos soins.",
        ],
        'services' => [
            'slug' => 'visite-avant-achat-remorquage',
            'seo' => "Visite avant achat de bateau et remorquage à Hendaye",
            'description' => "Visite technique avant achat avec essai moteur et rapport écrit, mise en vente, remorquage entre ports et renflouement au départ de Hendaye.",
            'alt' => "Bateau de travail bleu sur son ber",
            'intro' => ["L'atelier accompagne aussi l'achat, la vente et les coups durs : visite technique, remise en état avant annonce, remorquage, renflouement.", "Avant d'acheter, une visite à terre et un essai en mer donnent une idée claire des travaux à prévoir. Le rapport écrit sert de base pour discuter le prix."],
            'signes' => ["Vous avez trouvé un bateau et voulez un avis avant de signer", "Vous vendez et voulez une annonce avec un historique clair", "Le bateau doit changer de port sans son moteur", "Il a pris l'eau ou il est échoué"],
            'articles' => [],
            'titre' => 'Services complémentaires', 'vue' => 'tout', 'type' => 'autre', 'photo' => 'a-services',
            'resume' => 'Visite avant achat, mise en vente, remorquage ou renflouement.',
            'details' => ['Visite technique, essai moteur et rapport écrit avant achat', 'Remise en état et annonce pour vendre', "Remorquage entre ports et vers l'atelier", 'Renflouement et récupération après sinistre'],
            'note' => 'Pour une visite avant achat, prévoyez une semaine de délai.',
        ],
    ];

    /** @return array{0: string, 1: array<string, mixed>}|null Code et textes de l'activité. */
    public static function parSlug(string $slug): ?array
    {
        foreach (self::TOUTES as $code => $activite) {
            if ($slug === $activite['slug']) {
                return [$code, $activite];
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null Activité liée à une actualité. */
    public static function pourArticle(string $slug): ?array
    {
        return array_find(self::TOUTES, static fn (array $activite) => \in_array($slug, $activite['articles'], true));
    }
}
