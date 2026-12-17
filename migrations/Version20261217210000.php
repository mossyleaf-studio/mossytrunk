<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A taking remembers the item its units were taken from, an inventory line the items it counted before each move';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE stock_check_line ADD moves JSONB DEFAULT '[]' NOT NULL");
        $this->addSql('ALTER TABLE stock_check_line ALTER moves DROP DEFAULT');
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql(sprintf(
                "UPDATE %1\$s SET takings = (SELECT jsonb_agg(taking || jsonb_build_object('item', jsonb_build_object('productId', %1\$s.product_id::text, 'variant', %1\$s.variant)) ORDER BY position) FROM jsonb_array_elements(%1\$s.takings) WITH ORDINALITY AS taken(taking, position)) WHERE product_id IS NOT NULL",
                $table,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql(sprintf(
                "UPDATE %1\$s SET takings = (SELECT jsonb_agg(taking - 'item' ORDER BY position) FROM jsonb_array_elements(%1\$s.takings) WITH ORDINALITY AS taken(taking, position))",
                $table,
            ));
        }
        $this->addSql('ALTER TABLE stock_check_line DROP moves');
    }
}
