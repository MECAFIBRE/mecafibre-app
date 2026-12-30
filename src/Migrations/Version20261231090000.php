<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** SQL direct : l'outil de schéma recopierait toute la table des tickets pour ajouter ces colonnes. */
final class Version20261231090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lien entre les tickets et les navires, immatriculation et spam';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket ADD COLUMN immatriculation VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE ticket ADD COLUMN spam BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE ticket ADD COLUMN navire_achoisir BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE ticket ADD COLUMN navire_id INTEGER DEFAULT NULL CONSTRAINT FK_97A0ADA3D840FD82 REFERENCES navire (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_97A0ADA3D840FD82 ON ticket (navire_id)');
        $this->addSql('ALTER TABLE navire ADD COLUMN a_verifier BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE navire ADD COLUMN ticket_origine INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE proprietaire ADD COLUMN a_verifier BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_97A0ADA3D840FD82');

        foreach (['ticket' => ['navire_id', 'navire_achoisir', 'spam', 'immatriculation'], 'navire' => ['ticket_origine', 'a_verifier'], 'proprietaire' => ['a_verifier']] as $table => $colonnes) {
            foreach ($colonnes as $colonne) {
                $this->addSql("ALTER TABLE $table DROP COLUMN $colonne");
            }
        }
    }
}
