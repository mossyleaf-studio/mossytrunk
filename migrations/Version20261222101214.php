<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222101214 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Customers of the commissions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE customer (id UUID NOT NULL, kind VARCHAR(20) NOT NULL, name VARCHAR(255) NOT NULL, email VARCHAR(255) DEFAULT NULL, phone VARCHAR(50) DEFAULT NULL, billing_street VARCHAR(255) DEFAULT NULL, billing_postcode VARCHAR(20) DEFAULT NULL, billing_city VARCHAR(255) DEFAULT NULL, billing_country VARCHAR(255) DEFAULT NULL, contact_name VARCHAR(255) DEFAULT NULL, siret VARCHAR(14) DEFAULT NULL, vat_number VARCHAR(20) DEFAULT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_81398E0982D40A1F ON customer (workspace_id)');
        $this->addSql('ALTER TABLE customer ADD CONSTRAINT FK_81398E0982D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer DROP CONSTRAINT FK_81398E0982D40A1F');
        $this->addSql('DROP TABLE customer');
    }
}
