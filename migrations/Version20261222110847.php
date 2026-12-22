<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222110847 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commissions and their lines';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE commission (id UUID NOT NULL, title VARCHAR(255) NOT NULL, date DATE NOT NULL, note TEXT DEFAULT NULL, paid_on DATE DEFAULT NULL, workspace_id UUID NOT NULL, customer_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_1C65015882D40A1F ON commission (workspace_id)');
        $this->addSql('CREATE INDEX IDX_1C6501589395C3F3 ON commission (customer_id)');
        $this->addSql('CREATE TABLE commission_line (id UUID NOT NULL, name VARCHAR(255) NOT NULL, quantity INT NOT NULL, position INT NOT NULL, unit_price_cents INT NOT NULL, commission_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_94857314202D1EB2 ON commission_line (commission_id)');
        $this->addSql('ALTER TABLE commission ADD CONSTRAINT FK_1C65015882D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE commission ADD CONSTRAINT FK_1C6501589395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE commission_line ADD CONSTRAINT FK_94857314202D1EB2 FOREIGN KEY (commission_id) REFERENCES commission (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commission DROP CONSTRAINT FK_1C65015882D40A1F');
        $this->addSql('ALTER TABLE commission DROP CONSTRAINT FK_1C6501589395C3F3');
        $this->addSql('ALTER TABLE commission_line DROP CONSTRAINT FK_94857314202D1EB2');
        $this->addSql('DROP TABLE commission');
        $this->addSql('DROP TABLE commission_line');
    }
}
