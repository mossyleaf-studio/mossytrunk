<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An event keeps the day its application was sent; existing events have none';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD sent_on DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP sent_on');
    }
}
