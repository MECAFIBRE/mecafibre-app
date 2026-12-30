<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Réglages de l'admin et effacement des coordonnées des anciens propriétaires";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE reglage (code VARCHAR(80) NOT NULL, valeur VARCHAR(255) NOT NULL, PRIMARY KEY (code))');
        $this->addSql('ALTER TABLE proprietaire ADD COLUMN efface_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE reglage');
        $this->addSql('ALTER TABLE proprietaire DROP COLUMN efface_le');
    }
}
