<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A workspace has its contribution rates per year';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE workspace ADD contribution_rates JSONB DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workspace DROP contribution_rates');
    }
}
