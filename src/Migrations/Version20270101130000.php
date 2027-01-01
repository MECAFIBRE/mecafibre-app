<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Manutentions : mises à terre et mises à flot';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE manutention (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, bateau_nom VARCHAR(80) DEFAULT NULL, mise_aterre DATETIME DEFAULT NULL, mise_aflot DATETIME DEFAULT NULL, lieu VARCHAR(120) DEFAULT NULL, notes CLOB DEFAULT NULL, navire_id INTEGER DEFAULT NULL, CONSTRAINT FK_33DB9FF1D840FD82 FOREIGN KEY (navire_id) REFERENCES navire (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_33DB9FF1D840FD82 ON manutention (navire_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE manutention');
    }
}
