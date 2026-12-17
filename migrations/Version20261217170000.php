<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Order lines, order supplies and stock lots keep the moment they were taken or received when they are copied';
    }

    public function up(Schema $schema): void
    {
        foreach (['order_line' => 'taken_with', 'order_supply' => 'taken_with', 'stock_lot' => 'received_with'] as $table => $column) {
            $this->addSql(sprintf('ALTER TABLE %s ADD %s UUID DEFAULT NULL', $table, $column));
            $this->addSql(sprintf('UPDATE %s SET %s = id', $table, $column));
            $this->addSql(sprintf('ALTER TABLE %s ALTER %s SET NOT NULL', $table, $column));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_line DROP taken_with');
        $this->addSql('ALTER TABLE order_supply DROP taken_with');
        $this->addSql('ALTER TABLE stock_lot DROP received_with');
    }
}
