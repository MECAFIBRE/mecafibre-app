<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Interventions des navires, leurs photos et leurs anciennes versions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE intervention (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, jour DATE NOT NULL, type VARCHAR(30) NOT NULL, description CLOB NOT NULL, heures_moteur INTEGER DEFAULT NULL, minutes INTEGER DEFAULT NULL, pieces CLOB DEFAULT NULL, a_prevoir CLOB DEFAULT NULL, prevu_fait BOOLEAN DEFAULT 0 NOT NULL, reference VARCHAR(80) DEFAULT NULL, auteur VARCHAR(120) NOT NULL, enregistree_le DATETIME NOT NULL, navire_id INTEGER NOT NULL, ticket_id INTEGER DEFAULT NULL, CONSTRAINT FK_D11814ABD840FD82 FOREIGN KEY (navire_id) REFERENCES navire (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D11814AB700047D2 FOREIGN KEY (ticket_id) REFERENCES ticket (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D11814AB700047D2 ON intervention (ticket_id)');
        $this->addSql('CREATE INDEX idx_intervention_jour ON intervention (jour)');
        $this->addSql('CREATE INDEX IDX_D11814ABD840FD82 ON intervention (navire_id)');
        $this->addSql('CREATE TABLE intervention_intervenant (intervention_id INTEGER NOT NULL, intervenant_id INTEGER NOT NULL, PRIMARY KEY (intervention_id, intervenant_id), CONSTRAINT FK_D23959B8EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D23959BAB9A1716 FOREIGN KEY (intervenant_id) REFERENCES intervenant (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_D23959B8EAE3863 ON intervention_intervenant (intervention_id)');
        $this->addSql('CREATE INDEX IDX_D23959BAB9A1716 ON intervention_intervenant (intervenant_id)');
        $this->addSql('CREATE TABLE photo_intervention (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, moment VARCHAR(10) NOT NULL, intervention_id INTEGER NOT NULL, CONSTRAINT FK_5E731DB88EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_5E731DB88EAE3863 ON photo_intervention (intervention_id)');
        $this->addSql('CREATE TABLE version_intervention (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, contenu CLOB NOT NULL, auteur VARCHAR(120) NOT NULL, enregistree_le DATETIME NOT NULL, intervention_id INTEGER NOT NULL, CONSTRAINT FK_DB5DCFD48EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_DB5DCFD48EAE3863 ON version_intervention (intervention_id)');
        $this->addSql('ALTER TABLE ticket ADD COLUMN sans_intervention BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        foreach (['version_intervention', 'photo_intervention', 'intervention_intervenant', 'intervention'] as $table) {
            $this->addSql("DROP TABLE $table");
        }

        $this->addSql('ALTER TABLE ticket DROP COLUMN sans_intervention');
    }
}
