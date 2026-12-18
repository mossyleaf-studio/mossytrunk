<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Reporting\Application\CatalogueAlertCounts;
use App\Reporting\Application\CatalogueAlerts;
use App\Reporting\Application\KindAlerts;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;

final readonly class DoctrineCatalogueAlerts implements CatalogueAlerts
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function counts(): CatalogueAlertCounts
    {
        $rows = $this->connection->fetchAllAssociativeIndexed(
            <<<'SQL'
                SELECT kind,
                    COUNT(*) FILTER (WHERE free) AS without_cost,
                    COUNT(*) FILTER (WHERE low AND NOT negative) AS low_stock,
                    COUNT(*) FILTER (WHERE negative) AS negative_stock
                FROM (
                    SELECT p.kind, p.buying_price_cents = 0 AS free,
                        BOOL_OR(COALESCE(i.on_hand, 0) <= COALESCE(s.low_stock_threshold, 10)) AS low,
                        BOOL_OR(COALESCE(i.on_hand, 0) < 0) AS negative
                    FROM product p
                    CROSS JOIN LATERAL jsonb_array_elements_text(
                        CASE WHEN jsonb_array_length(p.variants::jsonb) = 0 THEN '[null]'::jsonb ELSE p.variants::jsonb END
                    ) AS slot(variant)
                    JOIN product_type t ON t.id = p.type_id
                    LEFT JOIN product_stock_setting s ON s.product_id = p.id
                    LEFT JOIN stock_item i ON i.product_id = p.id AND i.variant IS NOT DISTINCT FROM slot.variant
                    WHERE p.workspace_id = :workspace AND p.archived_at IS NULL AND t.archived_at IS NULL
                    GROUP BY p.id
                ) products
                GROUP BY kind
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );

        return new CatalogueAlertCounts(self::ofKind($rows['article'] ?? []), self::ofKind($rows['supply'] ?? []));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function ofKind(array $row): KindAlerts
    {
        return new KindAlerts(
            SqlValue::int($row['without_cost'] ?? 0),
            SqlValue::int($row['low_stock'] ?? 0),
            SqlValue::int($row['negative_stock'] ?? 0),
        );
    }
}
