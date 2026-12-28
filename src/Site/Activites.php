<?php

namespace App\Site;

/** Textes de la page Activités, repris sur l'accueil. */
final class Activites
{
    /**
     * « vue » est l'angle montré par le bateau 3D (assets/bateau.js), « type » le type de ticket proposé dans le formulaire.
     */
    public const TOUTES = [
        'mecanique' => [
            'titre' => 'Mécanique', 'vue' => 'moteur', 'type' => 'mecanique', 'photo' => 'a-moteur.jpg',
            'resume' => 'Révision, panne ou remotorisation, in-bord et hors-bord de 4 à 350 ch.',
            'details' => ['Vidange, filtres, turbine, anodes, courroies', 'Lecture des codes et paramètres sur calculateur', "Culasse, injection, embase, inverseur, ligne d'arbre", 'Remotorisation, berceau et alignement'],
            'note' => "Diagnostic au forfait, déduit du devis si les travaux sont confiés à l'atelier.",
        ],
        'electronique' => [
            'titre' => 'Électronique embarquée', 'vue' => 'elec', 'type' => 'electronique', 'photo' => 'a-elec.jpg',
            'resume' => 'Traceur, sondeur, pilote, VHF, batteries : pose, câblage et réglage.',
            'details' => ['Traceurs, sondeurs, radars, AIS et VHF', 'Pilotes automatiques, avec calibration en mer', 'Réseaux NMEA 2000 repris proprement', 'Tableaux électriques, batteries, panneaux solaires, LED'],
            'note' => 'Un schéma du câblage posé reste à bord.',
        ],
        'composite' => [
            'titre' => 'Composite', 'vue' => 'coque', 'type' => 'composite', 'photo' => 'a-coque.jpg',
            'resume' => 'Choc, fissure, osmose : réparation polyester et reprise de gelcoat.',
            'details' => ['Impacts, fissures et délaminations', 'Renforts de cloisons, bouchains et puits de dérive', "Traitement de l'osmose et cycle époxy", 'Fabrication de capots, trappes et supports'],
            'note' => 'Photos avant, pendant et après, remises avec la facture.',
        ],
        'entretien' => [
            'titre' => 'Entretien courant', 'vue' => 'lo', 'type' => 'entretien', 'photo' => 'a-carene.jpg',
            'resume' => "Sortie d'eau, carénage, antifouling, hivernage et remise à l'eau.",
            'details' => ['Nettoyage haute pression, préparation et antifouling', 'Sablage pour reprendre tout le fond', 'Hivernage du moteur et des circuits, bâchage', "Remise à l'eau, essais et contrôle des passe-coques"],
            'note' => "Forfait selon la longueur. L'automne et le printemps se réservent tôt.",
        ],
        'hydraulique' => [
            'titre' => 'Hydraulique', 'vue' => 'hydro', 'type' => 'hydraulique', 'photo' => 'a-hydro.jpg',
            'resume' => 'Direction dure, fuite, relevage bloqué : diagnostic et remise en pression.',
            'details' => ['Recherche de fuite, purge et remplacement du fluide', 'Vérins, joints et flexibles sertis sur mesure', 'Directions assistées et pompes', "Relevage d'embase et de plateformes"],
            'note' => "Les flexibles sont faits à l'atelier, sans attendre une commande.",
        ],
        'services' => [
            'titre' => 'Services complémentaires', 'vue' => 'tout', 'type' => 'autre', 'photo' => 'a-services.jpg',
            'resume' => 'Visite avant achat, mise en vente, remorquage ou renflouement.',
            'details' => ['Visite technique, essai moteur et rapport écrit avant achat', 'Remise en état et annonce pour vendre', "Remorquage entre ports et vers l'atelier", 'Renflouement et récupération après sinistre'],
            'note' => 'Pour une visite avant achat, prévoyez une semaine de délai.',
        ],
    ];
}
