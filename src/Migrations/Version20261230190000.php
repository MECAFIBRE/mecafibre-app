<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Validation des semaines de pointage et compteur de repos compensateur';
    }

    public function up(Schema $schema): void
    {
        $validation = $schema->createTable('validation_semaine');
        $validation->addColumn('id', 'integer', ['autoincrement' => true]);
        $validation->addColumn('intervenant_id', 'integer', ['notnull' => true]);
        $validation->addColumn('lundi', 'date_immutable');
        $validation->addColumn('salarie_le', 'datetime_immutable', ['notnull' => false]);
        $validation->addColumn('admin_le', 'datetime_immutable', ['notnull' => false]);
        $validation->addColumn('admin_par', 'string', ['length' => 120, 'notnull' => false]);
        $validation->addColumn('minutes_travaillees', 'integer', ['notnull' => true, 'default' => 0]);
        $validation->addColumn('minutes_repos', 'integer', ['notnull' => true, 'default' => 0]);
        $validation->setPrimaryKey(['id']);
        // Une seule validation par salarié et par semaine
        $validation->addUniqueIndex(['intervenant_id', 'lundi'], 'uniq_validation_semaine');
        $validation->addForeignKeyConstraint('intervenant', ['intervenant_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('validation_semaine');
    }
}
