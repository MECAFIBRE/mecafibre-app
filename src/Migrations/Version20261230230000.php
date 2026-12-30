<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Navires suivis par l\'atelier, leurs propriétaires, moteurs et photos';
    }

    public function up(Schema $schema): void
    {
        $navire = $schema->createTable('navire');
        $navire->addColumn('id', 'integer', ['autoincrement' => true]);
        $navire->addColumn('nom', 'string', ['length' => 80]);
        $navire->addColumn('nom_compare', 'string', ['length' => 120]);
        $navire->addColumn('immatriculation', 'string', ['length' => 40, 'notnull' => false]);
        $navire->addColumn('immatriculation_comparee', 'string', ['length' => 60]);
        $navire->addColumn('type', 'string', ['length' => 20, 'notnull' => false]);
        $navire->addColumn('annee', 'integer', ['notnull' => false]);

        foreach (['constructeur' => 120, 'modele' => 120, 'longueur' => 30, 'largeur' => 30, 'tirant_eau' => 30, 'poids' => 30, 'port' => 120, 'ponton' => 20, 'place' => 20, 'situation' => 20] as $colonne => $longueur) {
            $navire->addColumn($colonne, 'string', ['length' => $longueur, 'notnull' => false]);
        }

        $navire->addColumn('references_utiles', 'json');
        $navire->addColumn('cles_atelier', 'boolean');
        $navire->addColumn('crochet', 'string', ['length' => 20, 'notnull' => false]);
        $navire->addColumn('notes', 'text', ['notnull' => false]);
        $navire->addColumn('origine', 'string', ['length' => 20]);
        $navire->addColumn('cree_le', 'datetime_immutable');
        $navire->addColumn('cree_par', 'string', ['length' => 120]);
        $navire->setPrimaryKey(['id']);
        $navire->addIndex(['nom_compare'], 'idx_navire_nom_compare');
        $navire->addIndex(['immatriculation_comparee'], 'idx_navire_immatriculation_comparee');

        $proprietaire = $schema->createTable('proprietaire');
        $proprietaire->addColumn('id', 'integer', ['autoincrement' => true]);
        $proprietaire->addColumn('nom', 'string', ['length' => 160]);
        $proprietaire->addColumn('nom_compare', 'string', ['length' => 200]);
        $proprietaire->addColumn('telephone', 'string', ['length' => 40, 'notnull' => false]);
        $proprietaire->addColumn('telephone_compare', 'string', ['length' => 40]);
        $proprietaire->addColumn('email', 'string', ['length' => 180, 'notnull' => false]);
        $proprietaire->addColumn('adresse', 'text', ['notnull' => false]);
        $proprietaire->addColumn('notes', 'text', ['notnull' => false]);
        $proprietaire->addColumn('cree_le', 'datetime_immutable');
        $proprietaire->setPrimaryKey(['id']);

        $propriete = $schema->createTable('propriete_navire');
        $propriete->addColumn('id', 'integer', ['autoincrement' => true]);
        $propriete->addColumn('navire_id', 'integer');
        $propriete->addColumn('proprietaire_id', 'integer');
        $propriete->addColumn('depuis', 'date_immutable', ['notnull' => false]);
        $propriete->addColumn('jusqua', 'date_immutable', ['notnull' => false]);
        $propriete->setPrimaryKey(['id']);
        $propriete->addIndex(['navire_id']);
        $propriete->addIndex(['proprietaire_id']);
        $propriete->addForeignKeyConstraint('navire', ['navire_id'], ['id'], ['onDelete' => 'CASCADE']);
        $propriete->addForeignKeyConstraint('proprietaire', ['proprietaire_id'], ['id']);

        $moteur = $schema->createTable('moteur_navire');
        $moteur->addColumn('id', 'integer', ['autoincrement' => true]);
        $moteur->addColumn('navire_id', 'integer');
        $moteur->addColumn('marque', 'string', ['length' => 80, 'notnull' => false]);
        $moteur->addColumn('modele', 'string', ['length' => 120, 'notnull' => false]);
        $moteur->addColumn('numero_serie', 'string', ['length' => 80, 'notnull' => false]);
        $moteur->addColumn('annee', 'integer', ['notnull' => false]);
        $moteur->addColumn('heures', 'integer', ['notnull' => false]);
        $moteur->setPrimaryKey(['id']);
        $moteur->addIndex(['navire_id']);
        $moteur->addForeignKeyConstraint('navire', ['navire_id'], ['id'], ['onDelete' => 'CASCADE']);

        $photo = $schema->createTable('photo_navire');
        $photo->addColumn('id', 'integer', ['autoincrement' => true]);
        $photo->addColumn('navire_id', 'integer');
        $photo->addColumn('fichier', 'string', ['length' => 255]);
        $photo->addColumn('position', 'integer');
        $photo->setPrimaryKey(['id']);
        $photo->addIndex(['navire_id']);
        $photo->addForeignKeyConstraint('navire', ['navire_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        foreach (['photo_navire', 'moteur_navire', 'propriete_navire', 'proprietaire', 'navire'] as $table) {
            $schema->dropTable($table);
        }
    }
}
