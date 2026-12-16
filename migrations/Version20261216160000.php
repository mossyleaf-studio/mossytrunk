<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the oldest sale an import left waiting';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_connection ADD waiting_since TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_connection DROP waiting_since');
    }
}
