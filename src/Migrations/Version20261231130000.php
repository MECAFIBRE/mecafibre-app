<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Demandes de congés et solde de départ des salariés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande_conge (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, type VARCHAR(30) NOT NULL, debut DATE NOT NULL, fin DATE NOT NULL, statut VARCHAR(20) NOT NULL, reponse VARCHAR(255) DEFAULT NULL, decidee_par VARCHAR(120) DEFAULT NULL, decidee_le DATETIME DEFAULT NULL, reponse_vue BOOLEAN DEFAULT 1 NOT NULL, cree_le DATETIME NOT NULL, intervenant_id INTEGER NOT NULL, CONSTRAINT FK_D8061061AB9A1716 FOREIGN KEY (intervenant_id) REFERENCES intervenant (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_demande_conge_statut ON demande_conge (statut)');
        $this->addSql('CREATE INDEX IDX_D8061061AB9A1716 ON demande_conge (intervenant_id)');
        $this->addSql('ALTER TABLE intervenant ADD COLUMN conges_depuis DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE intervenant ADD COLUMN conges_precedents DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE intervenant ADD COLUMN conges_en_cours DOUBLE PRECISION DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervenant DROP COLUMN conges_en_cours');
        $this->addSql('ALTER TABLE intervenant DROP COLUMN conges_precedents');
        $this->addSql('ALTER TABLE intervenant DROP COLUMN conges_depuis');
        $this->addSql('DROP TABLE demande_conge');
    }
}
