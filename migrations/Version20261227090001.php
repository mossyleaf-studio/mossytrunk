<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inventory, order supply and supplier order lines keep the product name and show their current variant';
    }

    public function up(Schema $schema): void
    {
        foreach (['stock_check_line', 'order_supply', 'supplier_order_line'] as $table) {
            $this->addSql(\sprintf('ALTER TABLE %s ADD product_name VARCHAR(255) DEFAULT NULL', $table));
            $this->addSql(\sprintf(<<<'SQL'
                UPDATE %1$s SET product_name = COALESCE(
                    CASE WHEN right(label, char_length(' — ' || variant)) = ' — ' || variant
                        THEN left(label, -char_length(' — ' || variant)) END,
                    (
                        SELECT current.name
                        FROM (
                            SELECT CASE WHEN category.prefixes_names THEN category.name || ' ' || product.name ELSE product.name END AS name
                            FROM product
                            JOIN category ON category.id = product.category_id
                            WHERE product.id = %1$s.product_id
                        ) current
                        WHERE %1$s.label = current.name OR starts_with(%1$s.label, current.name || ' — ')
                    ),
                    CASE WHEN variant IS NULL THEN label ELSE regexp_replace(label, '^(.*) — .*$', '\1') END
                )
                SQL, $table));
            $this->addSql(\sprintf('ALTER TABLE %s ALTER product_name SET NOT NULL', $table));
            $this->addSql(\sprintf('ALTER TABLE %s DROP label', $table));
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The labels saved on past lines cannot be rebuilt.');
    }
}
