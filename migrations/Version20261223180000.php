<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A user links their MossyDew account and the planning steps are synced as tasks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mossydew_link (id UUID NOT NULL, user_id UUID NOT NULL, token TEXT NOT NULL, project_id VARCHAR(40) DEFAULT NULL, changes_cursor VARCHAR(40) DEFAULT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, failure VARCHAR(20) DEFAULT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX mossydew_link_user ON mossydew_link (user_id)');
        $this->addSql('CREATE INDEX IDX_C709EB182D40A1F ON mossydew_link (workspace_id)');
        $this->addSql('CREATE TABLE mossydew_task (id UUID NOT NULL, release_id UUID NOT NULL, step TEXT NOT NULL, task_id VARCHAR(40) NOT NULL, title TEXT NOT NULL, planned_on VARCHAR(10) DEFAULT NULL, due_on VARCHAR(10) DEFAULT NULL, project_id VARCHAR(40) DEFAULT NULL, done BOOLEAN NOT NULL, gone BOOLEAN NOT NULL, workspace_id UUID NOT NULL, link_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX mossydew_task_step ON mossydew_task (link_id, release_id, step)');
        $this->addSql('CREATE INDEX IDX_68A2DC6582D40A1F ON mossydew_task (workspace_id)');
        $this->addSql('CREATE INDEX IDX_68A2DC65ADA40271 ON mossydew_task (link_id)');
        $this->addSql('ALTER TABLE mossydew_link ADD CONSTRAINT FK_C709EB182D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE mossydew_link ADD CONSTRAINT FK_mossydew_link_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mossydew_task ADD CONSTRAINT FK_68A2DC6582D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE mossydew_task ADD CONSTRAINT FK_68A2DC65ADA40271 FOREIGN KEY (link_id) REFERENCES mossydew_link (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mossydew_link DROP CONSTRAINT FK_C709EB182D40A1F');
        $this->addSql('ALTER TABLE mossydew_link DROP CONSTRAINT FK_mossydew_link_user');
        $this->addSql('ALTER TABLE mossydew_task DROP CONSTRAINT FK_68A2DC6582D40A1F');
        $this->addSql('ALTER TABLE mossydew_task DROP CONSTRAINT FK_68A2DC65ADA40271');
        $this->addSql('DROP TABLE mossydew_link');
        $this->addSql('DROP TABLE mossydew_task');
    }
}
