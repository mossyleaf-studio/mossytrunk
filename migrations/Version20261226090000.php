<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Ulid;

final class Version20261226090000 extends AbstractMigration
{
    private const string SPLIT = <<<'SQL'
        (
            SELECT (ARRAY_AGG(id ORDER BY id))[1] AS kept_id,
                   ARRAY_AGG(id) AS ids,
                   SUM(on_hand) AS on_hand,
                   (ARRAY_AGG(last_unit_cost_cents ORDER BY id DESC) FILTER (WHERE last_unit_cost_cents IS NOT NULL))[1] AS last_unit_cost_cents,
                   (ARRAY_AGG(last_count_id ORDER BY last_count_id DESC) FILTER (WHERE last_count_id IS NOT NULL))[1] AS last_count_id
            FROM stock_item
            GROUP BY product_id, LOWER(variant)
            HAVING COUNT(*) > 1
        ) split
        SQL;

    public function getDescription(): string
    {
        return 'One stock item per product and variant ignoring case, spelled as the product sells it (merged items cannot be split again)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE stock_lot SET received_with = :moment
            FROM stock_item item, %s
            WHERE stock_lot.item_id = item.id AND item.id = ANY(split.ids)
                AND split.last_count_id > stock_lot.received_with
                AND (item.last_count_id IS NULL OR item.last_count_id <= stock_lot.received_with)
            SQL, self::SPLIT), ['moment' => (new Ulid())->toRfc4122()]);
        $this->addSql(\sprintf('UPDATE stock_lot SET item_id = split.kept_id FROM %s WHERE stock_lot.item_id = ANY(split.ids)', self::SPLIT));
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE stock_lot SET remaining = LEAST(stock_lot.remaining, GREATEST(0, ranked.on_hand - ranked.newer))
            FROM (
                SELECT lot.id, split.on_hand,
                       COALESCE(SUM(lot.remaining) OVER (PARTITION BY lot.item_id ORDER BY lot.received_at DESC, lot.id DESC ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING), 0) AS newer
                FROM stock_lot lot
                JOIN %s ON split.kept_id = lot.item_id
            ) ranked
            WHERE stock_lot.id = ranked.id
            SQL, self::SPLIT));
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE stock_item SET on_hand = split.on_hand, last_unit_cost_cents = split.last_unit_cost_cents, last_count_id = split.last_count_id
            FROM %s
            WHERE stock_item.id = split.kept_id
            SQL, self::SPLIT));
        $this->addSql(<<<'SQL'
            DELETE FROM stock_item
            WHERE id IN (SELECT id FROM (SELECT id, FIRST_VALUE(id) OVER (PARTITION BY product_id, LOWER(variant) ORDER BY id) AS kept_id FROM stock_item) ranked WHERE id <> kept_id)
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE stock_item SET variant = sold.label
            FROM product, jsonb_array_elements_text(product.variants::jsonb) AS sold(label)
            WHERE product.id = stock_item.product_id AND LOWER(sold.label) = LOWER(stock_item.variant) AND sold.label <> stock_item.variant
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Merged stock items cannot be split again.');
    }
}
