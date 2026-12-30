<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Heures de chantier déclarées sur la tablette, à valider par un responsable';
    }

    public function up(Schema $schema): void
    {
        $declaration = $schema->createTable('declaration_chantier');
        $declaration->addColumn('id', 'integer', ['autoincrement' => true]);
        $declaration->addColumn('intervenant_id', 'integer', ['notnull' => true]);
        $declaration->addColumn('jour', 'date_immutable');
        $declaration->addColumn('debut', 'time_immutable');
        $declaration->addColumn('fin', 'time_immutable');
        $declaration->addColumn('minutes_pause', 'integer', ['notnull' => true, 'default' => 0]);
        $declaration->addColumn('chantier', 'string', ['length' => 180]);
        $declaration->addColumn('statut', 'string', ['length' => 20]);
        $declaration->addColumn('reponse', 'text', ['notnull' => false]);
        $declaration->addColumn('decidee_par', 'string', ['length' => 120, 'notnull' => false]);
        $declaration->addColumn('decidee_le', 'datetime_immutable', ['notnull' => false]);
        $declaration->addColumn('cree_le', 'datetime_immutable');
        $declaration->setPrimaryKey(['id']);
        $declaration->addIndex(['statut'], 'idx_declaration_statut');
        $declaration->addIndex(['intervenant_id']);
        $declaration->addForeignKeyConstraint('intervenant', ['intervenant_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('declaration_chantier');
    }
}
