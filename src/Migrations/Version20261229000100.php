<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reprise de la photo unique des pièces dans la table des photos';
    }

    public function up(Schema $schema): void
    {
        // addSql() s'exécute avant les changements de structure : la copie précède la suppression
        $this->addSql('INSERT INTO photo_piece (fichier, position, piece_id) SELECT photo, 0, id FROM piece WHERE photo IS NOT NULL');
        $schema->getTable('piece')->dropColumn('photo');
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('piece')->addColumn('photo', 'string', ['length' => 255, 'notnull' => false]);
    }
}
