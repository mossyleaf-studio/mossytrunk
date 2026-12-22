<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222125358 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Quote and invoice templates, seller details and issued document numbers';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE document_settings (id UUID NOT NULL, first_invoice_number INT DEFAULT 1 NOT NULL, last_invoice_number INT DEFAULT NULL, last_quote_number INT DEFAULT 0 NOT NULL, seller_name VARCHAR(255) DEFAULT NULL, seller_address TEXT DEFAULT NULL, seller_siret VARCHAR(14) DEFAULT NULL, seller_vat_mention TEXT DEFAULT NULL, seller_payment_terms TEXT DEFAULT NULL, seller_payment_days INT DEFAULT 30 NOT NULL, seller_late_penalty_rate VARCHAR(255) DEFAULT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX document_settings_workspace ON document_settings (workspace_id)');
        $this->addSql('CREATE TABLE document_template (id UUID NOT NULL, kind VARCHAR(16) NOT NULL, content BYTEA NOT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX document_template_workspace_kind ON document_template (workspace_id, kind)');
        $this->addSql('CREATE INDEX IDX_18A1EEDA82D40A1F ON document_template (workspace_id)');
        $this->addSql('ALTER TABLE document_settings ADD CONSTRAINT FK_6A84519C82D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE document_template ADD CONSTRAINT FK_18A1EEDA82D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('DROP INDEX commission_document_commission_kind');
        $this->addSql('ALTER TABLE commission_document ADD number INT DEFAULT NULL');
        $this->addSql('ALTER TABLE commission_document ADD issued_on DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE commission_document ADD replaces_number INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX commission_document_commission_kind ON commission_document (commission_id, kind) WHERE (((kind)::text = \'quote\'::text) OR (number IS NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document_settings DROP CONSTRAINT FK_6A84519C82D40A1F');
        $this->addSql('ALTER TABLE document_template DROP CONSTRAINT FK_18A1EEDA82D40A1F');
        $this->addSql('DROP TABLE document_settings');
        $this->addSql('DROP TABLE document_template');
        $this->addSql('DROP INDEX commission_document_commission_kind');
        $this->addSql('ALTER TABLE commission_document DROP number');
        $this->addSql('ALTER TABLE commission_document DROP issued_on');
        $this->addSql('ALTER TABLE commission_document DROP replaces_number');
        $this->addSql('CREATE UNIQUE INDEX commission_document_commission_kind ON commission_document (commission_id, kind)');
    }
}
