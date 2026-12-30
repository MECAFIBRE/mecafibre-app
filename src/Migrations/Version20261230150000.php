<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Double authentification : secret du code et codes de secours des comptes';
    }

    public function up(Schema $schema): void
    {
        $utilisateur = $schema->getTable('utilisateur');
        // Les comptes déjà créés gardent ces colonnes vides et continuent de se connecter avec le seul mot de passe
        $utilisateur->addColumn('secret_code', 'string', ['length' => 64, 'notnull' => false]);
        $utilisateur->addColumn('codes_secours', 'json', ['notnull' => true, 'default' => '[]']);
    }

    public function down(Schema $schema): void
    {
        $utilisateur = $schema->getTable('utilisateur');
        $utilisateur->dropColumn('secret_code');
        $utilisateur->dropColumn('codes_secours');
    }
}
