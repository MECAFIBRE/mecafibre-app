<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Écrite avec l'API Schema pour fonctionner avec SQLite comme avec PostgreSQL. */
final class Version20261228230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables existantes : articles, bateaux, demandes, photos, pièces, utilisateurs';
    }

    public function up(Schema $schema): void
    {
        // Une base déjà créée avec doctrine:schema:update contient ces tables
        $this->skipIf($schema->hasTable('utilisateur'), 'Les tables existent déjà.');

        $table = $schema->createTable('photo_bateau');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('fichier', 'string', ['length' => 255]);
        $table->addColumn('texte_alternatif', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('position', 'integer');
        $table->addColumn('bateau_id', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['bateau_id'], 'IDX_F3DBC772A9706509');

        $table = $schema->createTable('demande');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('type', 'string', ['length' => 30]);
        $table->addColumn('nom', 'string', ['length' => 120]);
        $table->addColumn('email', 'string', ['length' => 180]);
        $table->addColumn('telephone', 'string', ['length' => 40]);
        $table->addColumn('port_attache', 'string', ['length' => 120, 'notnull' => false]);
        $table->addColumn('bateau_modele', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('bateau_longueur', 'string', ['length' => 60, 'notnull' => false]);
        $table->addColumn('motorisation', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('message', 'text');
        $table->addColumn('statut', 'string', ['length' => 20]);
        $table->addColumn('note_interne', 'text', ['notnull' => false]);
        $table->addColumn('recue_le', 'datetime_immutable');
        $table->addColumn('bateau_concerne_id', 'integer', ['notnull' => false]);
        $table->addColumn('piece_concernee_id', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['bateau_concerne_id'], 'IDX_2694D7A5FCCEDF8D');
        $table->addIndex(['piece_concernee_id'], 'IDX_2694D7A5A9F743A0');

        $table = $schema->createTable('utilisateur');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('email', 'string', ['length' => 180]);
        $table->addColumn('prenom_nom', 'string', ['length' => 120]);
        $table->addColumn('roles', 'json');
        $table->addColumn('password', 'string', ['length' => 255]);
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['email'], 'uniq_utilisateur_email');

        $table = $schema->createTable('bateau');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('nom', 'string', ['length' => 180]);
        $table->addColumn('slug', 'string', ['length' => 200]);
        $table->addColumn('type', 'string', ['length' => 80]);
        $table->addColumn('annee', 'string', ['length' => 60, 'notnull' => false]);
        $table->addColumn('longueur', 'string', ['length' => 60, 'notnull' => false]);
        $table->addColumn('moteur', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('port', 'string', ['length' => 120]);
        $table->addColumn('prix', 'integer');
        $table->addColumn('vendu', 'boolean');
        $table->addColumn('publie', 'boolean');
        $table->addColumn('description', 'text', ['notnull' => false]);
        $table->addColumn('travaux', 'text', ['notnull' => false]);
        $table->addColumn('caracteristiques', 'json');
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->addColumn('modifie_le', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['slug'], 'UNIQ_A664B05A989D9B62');

        $table = $schema->createTable('article');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('titre', 'string', ['length' => 200]);
        $table->addColumn('slug', 'string', ['length' => 220]);
        $table->addColumn('categorie', 'string', ['length' => 80]);
        $table->addColumn('extrait', 'text');
        $table->addColumn('contenu', 'text');
        $table->addColumn('photo', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('date_publication', 'date_immutable');
        $table->addColumn('publie', 'boolean');
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->addColumn('modifie_le', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['slug'], 'UNIQ_23A0E66989D9B62');

        $table = $schema->createTable('piece');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('nom', 'string', ['length' => 180]);
        $table->addColumn('slug', 'string', ['length' => 200]);
        $table->addColumn('reference', 'string', ['length' => 120, 'notnull' => false]);
        $table->addColumn('categorie', 'string', ['length' => 80]);
        $table->addColumn('etat', 'string', ['length' => 20]);
        $table->addColumn('description', 'text', ['notnull' => false]);
        $table->addColumn('prix', 'integer', ['notnull' => false]);
        $table->addColumn('disponible', 'boolean');
        $table->addColumn('publie', 'boolean');
        $table->addColumn('photo', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('cree_le', 'datetime_immutable');
        $table->addColumn('modifie_le', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['slug'], 'UNIQ_44CA0B23989D9B62');

        $table = $schema->createTable('messenger_messages');
        $table->addColumn('id', 'bigint', ['autoincrement' => true]);
        $table->addColumn('body', 'text');
        $table->addColumn('headers', 'text');
        $table->addColumn('queue_name', 'string', ['length' => 190]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->addColumn('available_at', 'datetime_immutable');
        $table->addColumn('delivered_at', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['queue_name', 'available_at', 'delivered_at', 'id'], 'IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750');

        $schema->getTable('photo_bateau')->addForeignKeyConstraint('bateau', ['bateau_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_F3DBC772A9706509');
        $schema->getTable('demande')->addForeignKeyConstraint('bateau', ['bateau_concerne_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_2694D7A5FCCEDF8D');
        $schema->getTable('demande')->addForeignKeyConstraint('piece', ['piece_concernee_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_2694D7A5A9F743A0');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('messenger_messages');
        $schema->dropTable('photo_bateau');
        $schema->dropTable('demande');
        $schema->dropTable('bateau');
        $schema->dropTable('piece');
        $schema->dropTable('article');
        $schema->dropTable('utilisateur');
    }
}
