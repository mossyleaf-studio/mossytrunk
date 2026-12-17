<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Order lines and order supplies keep each batch of units with the moment it was taken';
    }

    public function up(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD takings JSONB DEFAULT NULL', $table));
            $this->addSql(sprintf("UPDATE %s SET takings = jsonb_build_array(jsonb_build_object('takenWith', taken_with::text, 'quantity', quantity))", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER takings SET NOT NULL', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP taken_with', $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD taken_with UUID DEFAULT NULL', $table));
            $this->addSql(sprintf("UPDATE %s SET taken_with = (takings->0->>'takenWith')::uuid", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER taken_with SET NOT NULL', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP takings', $table));
        }
    }
}
