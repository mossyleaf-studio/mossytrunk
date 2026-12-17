<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An order line whose cost is unknown stores NULL instead of 0';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_line ALTER cost_cents DROP NOT NULL');
        $this->addSql('UPDATE order_line SET cost_cents = NULL WHERE cost_cents = 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE order_line SET cost_cents = 0 WHERE cost_cents IS NULL');
        $this->addSql('ALTER TABLE order_line ALTER cost_cents SET NOT NULL');
    }
}
