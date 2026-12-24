<?php

declare(strict_types=1);

namespace App\Accounting\Infrastructure\Persistence\Doctrine;

use App\Accounting\Application\ExportOrders\OrderExportRow;
use App\Accounting\Application\ExportOrders\OrdersExport;
use App\Order\Domain\PaymentMethod;
use App\Reporting\Infrastructure\Persistence\Doctrine\SalePeriodBounds;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final readonly class DoctrineOrdersExport implements OrdersExport
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function within(DateRange $period): array
    {
        [$from, $until] = SalePeriodBounds::of($period);

        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT o.reference, o.placed_at, o.source, o.payment_method, e.name AS event_name,
                    o.subtotal_cents, o.discount_total_cents, o.shipping_cents, o.total_cents,
                    o.cost_of_goods_cents, o.supplies_cost_cents, o.channel_costs_cents,
                    o.total_cents::bigint - o.cost_of_goods_cents - o.supplies_cost_cents - o.channel_costs_cents AS margin,
                    l.items, l.detail, s.sale_references
                FROM "order" o
                LEFT JOIN event e ON e.id = o.event_id
                LEFT JOIN LATERAL (
                    SELECT COALESCE(SUM(quantity), 0) AS items,
                        COALESCE(STRING_AGG(quantity::text || ' × ' || CASE WHEN variant IS NULL THEN product_name ELSE product_name || ' — ' || variant END, ', ' ORDER BY id), '') AS detail
                    FROM order_line WHERE order_id = o.id
                ) l ON TRUE
                LEFT JOIN LATERAL (
                    SELECT COALESCE(STRING_AGG(reference, ', ' ORDER BY id), '') AS sale_references
                    FROM order_imported_sale WHERE order_id = o.id
                ) s ON TRUE
                WHERE o.workspace_id = :workspace AND o.status = 'open'
                    AND o.placed_at >= :from AND o.placed_at < :until
                ORDER BY o.placed_at, o.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'from' => $from, 'until' => $until],
            ['from' => Types::DATETIMETZ_IMMUTABLE, 'until' => Types::DATETIMETZ_IMMUTABLE],
        );

        return array_map(static fn (array $row): OrderExportRow => new OrderExportRow(
            SqlValue::string($row['reference']),
            SqlValue::string($row['sale_references']),
            new \DateTimeImmutable(SqlValue::string($row['placed_at'])),
            SqlValue::string($row['source']),
            SqlValue::nullableString($row['event_name']),
            null === $row['payment_method'] ? null : PaymentMethod::from(SqlValue::string($row['payment_method'])),
            SqlValue::int($row['items']),
            SqlValue::string($row['detail']),
            Money::cents(SqlValue::int($row['subtotal_cents'])),
            Money::cents(SqlValue::int($row['discount_total_cents'])),
            Money::cents(SqlValue::int($row['shipping_cents'])),
            Money::cents(SqlValue::int($row['total_cents'])),
            Money::cents(SqlValue::int($row['cost_of_goods_cents'])),
            Money::cents(SqlValue::int($row['supplies_cost_cents'])),
            Money::cents(SqlValue::int($row['channel_costs_cents'])),
            Money::cents(SqlValue::int($row['margin'])),
        ), $rows);
    }
}
