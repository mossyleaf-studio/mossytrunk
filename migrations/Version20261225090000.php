<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The planned work of a commission, and the default margin added to its estimate';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planning_settings ADD commission_margin INT DEFAULT 40 NOT NULL');
        $this->addSql('CREATE TABLE commission_plan (id UUID NOT NULL, commission_id UUID NOT NULL, estimate_halves INT NOT NULL, margin_percent INT NOT NULL, start_day DATE NOT NULL, delivery_day DATE DEFAULT NULL, worked_days JSON DEFAULT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_98CB9C9F202D1EB2 ON commission_plan (commission_id)');
        $this->addSql('CREATE INDEX IDX_98CB9C9F82D40A1F ON commission_plan (workspace_id)');
        $this->addSql('ALTER TABLE commission_plan ADD CONSTRAINT FK_98CB9C9F82D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE commission_plan ADD CONSTRAINT FK_commission_plan_commission FOREIGN KEY (commission_id) REFERENCES commission (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE commission_plan');
        $this->addSql('ALTER TABLE planning_settings DROP commission_margin');
    }
}
