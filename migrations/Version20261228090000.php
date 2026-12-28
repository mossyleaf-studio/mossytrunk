<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An event has a priority, an attendance and notes; existing events have priority 0';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD priority INT DEFAULT 0 NOT NULL, ADD attendance INT DEFAULT NULL, ADD notes TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE event ALTER priority DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP priority, DROP attendance, DROP notes');
    }
}
