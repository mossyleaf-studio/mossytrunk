<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace.invited: an invitation only joins a workspace an invitation opened; every existing workspace counts as invited so their members keep it';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workspace ADD invited BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE workspace SET invited = true');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workspace DROP invited');
    }
}
