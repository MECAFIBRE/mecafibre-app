<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Photos et caractéristiques des pièces, photos des clients, page de suivi des tickets';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('photo_piece');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('fichier', 'string', ['length' => 255]);
        $table->addColumn('texte_alternatif', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('position', 'integer');
        $table->addColumn('piece_id', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['piece_id'], 'IDX_FE9B0C94C40FCFA8');
        $table->addForeignKeyConstraint('piece', ['piece_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_FE9B0C94C40FCFA8');

        $table = $schema->createTable('photo_client');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('fichier', 'string', ['length' => 255]);
        $table->addColumn('ticket_id', 'integer', ['notnull' => false]);
        $table->addColumn('demande_id', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['ticket_id'], 'IDX_92FB737D700047D2');
        $table->addIndex(['demande_id'], 'IDX_92FB737D80E95E18');
        $table->addForeignKeyConstraint('ticket', ['ticket_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_92FB737D700047D2');
        $table->addForeignKeyConstraint('demande', ['demande_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_92FB737D80E95E18');

        $schema->getTable('piece')->addColumn('caracteristiques', 'json', ['default' => '[]']);

        $table = $schema->getTable('ticket');
        $table->addColumn('jeton', 'string', ['length' => 32, 'notnull' => false]);
        $table->addUniqueIndex(['jeton'], 'UNIQ_97A0ADA32CF647B');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('photo_piece');
        $schema->dropTable('photo_client');
        $schema->getTable('piece')->dropColumn('caracteristiques');
        $table = $schema->getTable('ticket');
        $table->dropIndex('UNIQ_97A0ADA32CF647B');
        $table->dropColumn('jeton');
    }
}
