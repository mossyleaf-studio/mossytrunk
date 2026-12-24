<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Product\Domain\ProductKind;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Domain\ArticleTotals;
use App\Reporting\Domain\ProductSales;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineProductSalesLedger implements ProductSalesLedger
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function ofEvent(Ulid $eventId): array
    {
        return $this->sales('l.product_id, l.variant, l.outside_catalogue, CASE WHEN l.outside_catalogue THEN l.product_name END', 'l.variant', 'o.event_id = :event', ['event' => $eventId->toRfc4122()]);
    }

    public function within(DateRange $period): array
    {
        [$from, $until] = SalePeriodBounds::of($period);

        return $this->sales(
            'l.product_id',
            'NULL',
            'l.product_id IS NOT NULL AND o.placed_at >= :from AND o.placed_at < :until',
            ['from' => $from, 'until' => $until],
            ['from' => Types::DATETIMETZ_IMMUTABLE, 'until' => Types::DATETIMETZ_IMMUTABLE],
        );
    }

    public function articleTotals(DateRange $period): ArticleTotals
    {
        [$from, $until] = SalePeriodBounds::of($period);
        [$row] = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT COUNT(DISTINCT o.id) AS orders,
                    COALESCE(SUM(l.unit_price_cents::bigint * l.quantity), 0) AS gross,
                    COALESCE(SUM(l.unit_price_cents::bigint * l.quantity - l.discount_cents), 0) AS revenue,
                    COALESCE(SUM(l.cost_cents), 0) AS cost,
                    COALESCE(SUM(l.unit_price_cents::bigint * l.quantity - l.discount_cents) FILTER (WHERE l.cost_cents IS NULL), 0) AS unknown_cost_revenue
                FROM order_line l
                JOIN "order" o ON o.id = l.order_id
                JOIN product p ON p.id = l.product_id
                WHERE o.workspace_id = :workspace AND o.status = 'open' AND p.kind = :article AND o.placed_at >= :from AND o.placed_at < :until
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'article' => ProductKind::Article->value, 'from' => $from, 'until' => $until],
            ['from' => Types::DATETIMETZ_IMMUTABLE, 'until' => Types::DATETIMETZ_IMMUTABLE],
        );

        return new ArticleTotals(
            SqlValue::int($row['orders']),
            Money::cents(SqlValue::int($row['gross'])),
            Money::cents(SqlValue::int($row['revenue'])),
            Money::cents(SqlValue::int($row['cost'])),
            Money::cents(SqlValue::int($row['unknown_cost_revenue'])),
        );
    }

    public function ofProduct(Ulid $productId, ?DateRange $period = null): ?ProductSales
    {
        [$from, $until] = null === $period ? [null, null] : SalePeriodBounds::of($period);

        return $this->sales(
            'l.product_id',
            'NULL',
            'l.product_id = :product AND (CAST(:from AS timestamptz) IS NULL OR (o.placed_at >= :from AND o.placed_at < :until))',
            ['product' => $productId->toRfc4122(), 'from' => $from, 'until' => $until],
            ['from' => Types::DATETIMETZ_IMMUTABLE, 'until' => Types::DATETIMETZ_IMMUTABLE],
        )[0] ?? null;
    }

    /**
     * @param array<string, string|\DateTimeImmutable|null> $parameters
     * @param array<string, string>                         $categories
     *
     * @return list<ProductSales>
     */
    private function sales(string $group, string $variant, string $condition, array $parameters, array $categories = []): array
    {
        return array_map(self::productSales(...), $this->rows($group, $variant, $condition, $parameters, $categories));
    }

    /**
     * @param array<string, string|\DateTimeImmutable|null> $parameters
     * @param array<string, string>                         $categories
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $group, string $variant, string $condition, array $parameters, array $categories = []): array
    {
        return $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT l.product_id AS product_id, {$variant} AS variant,
                    (ARRAY_AGG(l.product_name ORDER BY o.placed_at DESC, l.id))[1] AS product_name,
                    SUM(l.quantity) AS quantity, SUM(l.unit_price_cents::bigint * l.quantity) AS gross,
                    SUM(l.unit_price_cents::bigint * l.quantity - l.discount_cents) AS sales,
                    SUM(COALESCE(l.cost_cents, 0)) AS cost, BOOL_OR(l.cost_cents IS NULL) AS unknown_cost, BOOL_OR(l.outside_catalogue) AS outside_catalogue,
                    SUM(CASE WHEN l.discount_cents > 0 THEN l.quantity ELSE 0 END) AS discounted_units,
                    SUM(CASE WHEN l.discount_cents > 0 THEN l.unit_price_cents::bigint * l.quantity ELSE 0 END) AS discounted_gross
                FROM order_line l
                JOIN "order" o ON o.id = l.order_id
                WHERE o.workspace_id = :workspace AND o.status = 'open' AND {$condition}
                GROUP BY {$group}
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), ...$parameters],
            $categories,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function productSales(array $row): ProductSales
    {
        $name = SqlValue::string($row['product_name']);
        $variant = SqlValue::nullableString($row['variant']);

        return new ProductSales(
            VariantLabel::display($name, $variant),
            SqlValue::ulid($row['product_id']),
            $name,
            $variant,
            SqlValue::int($row['quantity']),
            Money::cents(SqlValue::int($row['gross'])),
            Money::cents(SqlValue::int($row['sales'])),
            Money::cents(SqlValue::int($row['cost'])),
            SqlValue::bool($row['unknown_cost']),
            SqlValue::int($row['discounted_units']),
            Money::cents(SqlValue::int($row['discounted_gross'])),
            SqlValue::bool($row['outside_catalogue']),
        );
    }
}
