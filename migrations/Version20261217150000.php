<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An order line and a supply remember the units an inventory gap explained and when they left the stock';
    }

    public function up(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql("ALTER TABLE $table ADD explained INT DEFAULT 0 NOT NULL");
            $this->addSql("ALTER TABLE $table ADD withdrawn_at UUID");
            $this->addSql("UPDATE $table SET withdrawn_at = id");
            $this->addSql("ALTER TABLE $table ALTER withdrawn_at SET NOT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql("ALTER TABLE $table DROP explained");
            $this->addSql("ALTER TABLE $table DROP withdrawn_at");
        }
    }
}
