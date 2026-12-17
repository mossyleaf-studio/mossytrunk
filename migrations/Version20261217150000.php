<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An order line and a supply remember the units an inventory gap explained';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_line ADD explained INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE order_supply ADD explained INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_line DROP explained');
        $this->addSql('ALTER TABLE order_supply DROP explained');
    }
}
