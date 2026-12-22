<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222121215 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commission documents: the quote and the invoice of a commission, stored as PDF';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE commission_document (id UUID NOT NULL, kind VARCHAR(16) NOT NULL, content BYTEA NOT NULL, commission_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX commission_document_commission_kind ON commission_document (commission_id, kind)');
        $this->addSql('CREATE INDEX IDX_5E138D44202D1EB2 ON commission_document (commission_id)');
        $this->addSql('ALTER TABLE commission_document ADD CONSTRAINT FK_5E138D44202D1EB2 FOREIGN KEY (commission_id) REFERENCES commission (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commission_document DROP CONSTRAINT FK_5E138D44202D1EB2');
        $this->addSql('DROP TABLE commission_document');
    }
}
