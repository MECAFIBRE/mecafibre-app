<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pointage : code personnel et horaire de contrat des intervenants, table des pointages';
    }

    public function up(Schema $schema): void
    {
        $intervenant = $schema->getTable('intervenant');
        $intervenant->addColumn('code_pointage', 'string', ['length' => 255, 'notnull' => false]);
        // 2100 minutes = 35 heures, l'horaire par défaut
        $intervenant->addColumn('minutes_contrat', 'integer', ['notnull' => true, 'default' => 2100]);

        $pointage = $schema->createTable('pointage');
        $pointage->addColumn('id', 'integer', ['autoincrement' => true]);
        $pointage->addColumn('intervenant_id', 'integer', ['notnull' => true]);
        $pointage->addColumn('type', 'string', ['length' => 20]);
        $pointage->addColumn('moment', 'datetime_immutable');
        $pointage->addColumn('source', 'string', ['length' => 20]);
        $pointage->addColumn('saisi_par', 'string', ['length' => 120]);
        $pointage->addColumn('corrige_id', 'integer', ['notnull' => false]);
        $pointage->addColumn('motif', 'text', ['notnull' => false]);
        $pointage->addColumn('cle_unicite', 'string', ['length' => 64]);
        $pointage->addColumn('cree_le', 'datetime_immutable');
        $pointage->setPrimaryKey(['id']);
        $pointage->addUniqueIndex(['cle_unicite'], 'uniq_pointage_cle');
        $pointage->addIndex(['moment'], 'idx_pointage_moment');
        $pointage->addIndex(['intervenant_id']);
        $pointage->addForeignKeyConstraint('intervenant', ['intervenant_id'], ['id']);
        // Une ligne corrigée n'est jamais supprimée, mais la contrainte évite une référence cassée
        $pointage->addForeignKeyConstraint('pointage', ['corrige_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('pointage');
        $intervenant = $schema->getTable('intervenant');
        $intervenant->dropColumn('code_pointage');
        $intervenant->dropColumn('minutes_contrat');
    }
}
