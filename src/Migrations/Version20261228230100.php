<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Écrite avec l'API Schema pour fonctionner avec SQLite comme avec PostgreSQL. */
final class Version20261228230100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tickets : intervenants, tickets, notes et historique';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('note_ticket');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('texte', 'text');
        $table->addColumn('auteur', 'string', ['length' => 120]);
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->addColumn('ticket_id', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['ticket_id'], 'IDX_8F72FA77700047D2');

        $table = $schema->createTable('evenement_ticket');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('libelle', 'string', ['length' => 255]);
        $table->addColumn('auteur', 'string', ['length' => 120]);
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->addColumn('ticket_id', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['ticket_id'], 'IDX_24557D21700047D2');

        $table = $schema->createTable('intervenant');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('prenom', 'string', ['length' => 60]);
        $table->addColumn('type', 'string', ['length' => 20]);
        $table->addColumn('specialites', 'json');
        $table->addColumn('couleur', 'string', ['length' => 7]);
        $table->addColumn('telephone', 'string', ['length' => 40, 'notnull' => false]);
        $table->addColumn('actif', 'boolean');
        $table->setPrimaryKey(['id']);

        $table = $schema->createTable('ticket');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('bateau_nom', 'string', ['length' => 80]);
        $table->addColumn('place', 'string', ['length' => 20]);
        $table->addColumn('bateau_modele', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('type', 'string', ['length' => 30]);
        $table->addColumn('urgent', 'boolean');
        $table->addColumn('description', 'text');
        $table->addColumn('prenom', 'string', ['length' => 80]);
        $table->addColumn('nom', 'string', ['length' => 80]);
        $table->addColumn('telephone', 'string', ['length' => 40]);
        $table->addColumn('email', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('client_present', 'boolean');
        $table->addColumn('statut', 'string', ['length' => 20]);
        $table->addColumn('duree_estimee', 'integer', ['notnull' => false]);
        $table->addColumn('duree_reelle', 'integer', ['notnull' => false]);
        $table->addColumn('debut_prevu', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('motif_standby', 'string', ['length' => 20, 'notnull' => false]);
        $table->addColumn('recu_le', 'datetime_immutable');
        $table->addColumn('termine_le', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('intervenant_id', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['statut'], 'idx_ticket_statut');
        $table->addIndex(['debut_prevu'], 'idx_ticket_debut_prevu');
        $table->addIndex(['intervenant_id'], 'IDX_97A0ADA3AB9A1716');

        $schema->getTable('note_ticket')->addForeignKeyConstraint('ticket', ['ticket_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_8F72FA77700047D2');
        $schema->getTable('evenement_ticket')->addForeignKeyConstraint('ticket', ['ticket_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_24557D21700047D2');
        $schema->getTable('ticket')->addForeignKeyConstraint('intervenant', ['intervenant_id'], ['id'], [], 'FK_97A0ADA3AB9A1716');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('evenement_ticket');
        $schema->dropTable('note_ticket');
        $schema->dropTable('ticket');
        $schema->dropTable('intervenant');
    }
}
