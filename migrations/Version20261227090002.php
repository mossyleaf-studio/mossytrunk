<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A discount target holds a variant label as long as any other';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discount_condition_target ALTER variant TYPE VARCHAR(255)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discount_condition_target ALTER variant TYPE VARCHAR(100)');
    }
}
