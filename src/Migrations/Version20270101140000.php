<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tickets en attente de pièces';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket ADD COLUMN pieces_attendues VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE ticket SET statut = 'nouveau' WHERE statut = 'attente_pieces'");
        $this->addSql('ALTER TABLE ticket DROP COLUMN pieces_attendues');
    }
}
