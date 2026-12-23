<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A commission line holds optional details';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commission_line ADD details TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commission_line DROP details');
    }
}
