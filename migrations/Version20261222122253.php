<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222122253 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Yearly artiste-auteur declarations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE artist_author_declaration (id UUID NOT NULL, year INT NOT NULL, declared_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, income_cents INT NOT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX artist_author_declaration_workspace_year ON artist_author_declaration (workspace_id, year)');
        $this->addSql('CREATE INDEX IDX_5DC642B682D40A1F ON artist_author_declaration (workspace_id)');
        $this->addSql('ALTER TABLE artist_author_declaration ADD CONSTRAINT FK_5DC642B682D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artist_author_declaration DROP CONSTRAINT FK_5DC642B682D40A1F');
        $this->addSql('DROP TABLE artist_author_declaration');
    }
}
