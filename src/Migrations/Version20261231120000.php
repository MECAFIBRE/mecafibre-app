<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Rappels d'entretien des navires";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rappel_entretien (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, libelle VARCHAR(180) NOT NULL, echeance DATE DEFAULT NULL, heures INTEGER DEFAULT NULL, fait_le DATETIME DEFAULT NULL, navire_id INTEGER NOT NULL, CONSTRAINT FK_70528CB3D840FD82 FOREIGN KEY (navire_id) REFERENCES navire (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_70528CB3D840FD82 ON rappel_entretien (navire_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE rappel_entretien');
    }
}
