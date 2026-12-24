<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A quote takes the number after the highest existing one: no counter is stored';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document_settings DROP last_quote_number');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document_settings ADD last_quote_number INT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE document_settings s SET last_quote_number = COALESCE((SELECT MAX(d.number) FROM commission_document d JOIN commission c ON c.id = d.commission_id WHERE d.kind = 'quote' AND c.workspace_id = s.workspace_id), 0)");
    }
}
