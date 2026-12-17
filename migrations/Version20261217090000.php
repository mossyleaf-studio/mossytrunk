<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217090000 extends AbstractMigration
{
    private const string KEPT_ITEM = 'FIRST_VALUE(id) OVER (PARTITION BY product_id, variant ORDER BY id)';

    public function getDescription(): string
    {
        return 'One stock item per product and variant: merge duplicates (units summed, lots moved, merged items cannot be split again by down()), then a unique index';
    }

    public function up(Schema $schema): void
    {
        foreach ($this->mergeDuplicates() as $statement) {
            $this->addSql($statement);
        }
        $this->addSql('DROP INDEX stock_item_product_idx');
        $this->addSql('CREATE UNIQUE INDEX stock_item_product_variant_uniq ON stock_item (product_id, variant) NULLS NOT DISTINCT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX stock_item_product_variant_uniq');
        $this->addSql('CREATE INDEX stock_item_product_idx ON stock_item (product_id)');
    }

    /**
     * @return list<string>
     */
    private function mergeDuplicates(): array
    {
        return [
            <<<'SQL'
                UPDATE stock_item kept SET on_hand = merged.on_hand, last_unit_cost_cents = merged.last_unit_cost_cents
                FROM (
                    SELECT (ARRAY_AGG(id ORDER BY id))[1] AS kept_id,
                           SUM(on_hand) AS on_hand,
                           (ARRAY_AGG(last_unit_cost_cents ORDER BY id DESC) FILTER (WHERE last_unit_cost_cents IS NOT NULL))[1] AS last_unit_cost_cents
                    FROM stock_item
                    GROUP BY product_id, variant
                    HAVING COUNT(*) > 1
                ) merged
                WHERE kept.id = merged.kept_id
                SQL,
            \sprintf(<<<'SQL'
                UPDATE stock_lot SET item_id = ranked.kept_id
                FROM (SELECT id, %s AS kept_id FROM stock_item) ranked
                WHERE stock_lot.item_id = ranked.id AND ranked.id <> ranked.kept_id
                SQL, self::KEPT_ITEM),
            \sprintf(<<<'SQL'
                DELETE FROM stock_item
                WHERE id IN (SELECT id FROM (SELECT id, %s AS kept_id FROM stock_item) ranked WHERE id <> kept_id)
                SQL, self::KEPT_ITEM),
        ];
    }
}
