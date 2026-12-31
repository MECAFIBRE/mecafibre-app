<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tickets attribués à plusieurs personnes, avec le temps de chacune';
    }

    public function up(Schema $schema): void
    {
        // Retirer une colonne recrée la table ticket : avec les clés étrangères actives, ses notes et photos seraient effacées
        $this->abortIf(1 === (int) $this->connection->fetchOne('PRAGMA foreign_keys'), 'Les clés étrangères SQLite doivent être désactivées pendant cette migration.');

        $this->addSql('CREATE TABLE affectation_ticket (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, minutes INTEGER DEFAULT NULL, fini_le DATETIME DEFAULT NULL, ticket_id INTEGER NOT NULL, intervenant_id INTEGER NOT NULL, CONSTRAINT FK_4F71B51F700047D2 FOREIGN KEY (ticket_id) REFERENCES ticket (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_4F71B51FAB9A1716 FOREIGN KEY (intervenant_id) REFERENCES intervenant (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX uniq_affectation_ticket ON affectation_ticket (ticket_id, intervenant_id)');
        $this->addSql('CREATE INDEX IDX_4F71B51F700047D2 ON affectation_ticket (ticket_id)');
        $this->addSql('CREATE INDEX IDX_4F71B51FAB9A1716 ON affectation_ticket (intervenant_id)');
        $this->addSql("INSERT INTO affectation_ticket (ticket_id, intervenant_id, minutes, fini_le)
            SELECT id, intervenant_id, CASE WHEN statut = 'termine' THEN duree_reelle END, CASE WHEN statut = 'termine' THEN COALESCE(termine_le, recu_le) END
            FROM ticket WHERE intervenant_id IS NOT NULL ORDER BY id");

        $ticket = $schema->getTable('ticket');
        $ticket->removeForeignKey('FK_97A0ADA3AB9A1716');
        $ticket->dropIndex('IDX_97A0ADA3AB9A1716');
        $ticket->dropColumn('intervenant_id');
    }

    /** Un ticket ne garde alors que la première personne. Le temps total du ticket ne change pas. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket ADD COLUMN intervenant_id INTEGER DEFAULT NULL CONSTRAINT FK_97A0ADA3AB9A1716 REFERENCES intervenant (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('UPDATE ticket SET intervenant_id = (SELECT a.intervenant_id FROM affectation_ticket a WHERE a.ticket_id = ticket.id ORDER BY a.id LIMIT 1)');
        $this->addSql('CREATE INDEX IDX_97A0ADA3AB9A1716 ON ticket (intervenant_id)');
        $this->addSql('DROP TABLE affectation_ticket');
    }
}
