<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230231500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pointages de secours faits sans réseau, à valider par un responsable';
    }

    public function up(Schema $schema): void
    {
        $secours = $schema->createTable('pointage_secours');
        $secours->addColumn('id', 'integer', ['autoincrement' => true]);
        $secours->addColumn('intervenant_id', 'integer');
        $secours->addColumn('type', 'string', ['length' => 20]);
        $secours->addColumn('moment', 'datetime_immutable');
        $secours->addColumn('cle_unicite', 'string', ['length' => 64]);
        $secours->addColumn('recu_le', 'datetime_immutable');
        $secours->addColumn('statut', 'string', ['length' => 20]);
        $secours->addColumn('motif_refus', 'text', ['notnull' => false]);
        $secours->addColumn('decide_par', 'string', ['length' => 180, 'notnull' => false]);
        $secours->addColumn('decide_le', 'datetime_immutable', ['notnull' => false]);
        $secours->setPrimaryKey(['id']);
        $secours->addIndex(['intervenant_id']);
        $secours->addIndex(['statut'], 'idx_pointage_secours_statut');
        $secours->addUniqueIndex(['cle_unicite'], 'uniq_pointage_secours_cle');
        $secours->addForeignKeyConstraint('intervenant', ['intervenant_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('pointage_secours');
    }
}
