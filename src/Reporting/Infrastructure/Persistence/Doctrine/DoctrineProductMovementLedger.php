<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Reporting\Application\ProductMovement;
use App\Reporting\Application\ProductMovementLedger;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineProductMovementLedger implements ProductMovementLedger
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function sales(Ulid $productId, \Closure $labelOfSource): array
    {
        return array_map(
            fn (array $row): ProductMovement => $this->movement($row, 'sale', '/orders/', SqlValue::nullableString($row['event_name']) ?? $labelOfSource(SqlValue::string($row['source']))),
            $this->rows(
                <<<'SQL'
                    SELECT o.id AS link_id, o.placed_at AS at, l.variant, -l.quantity AS quantity, COALESCE(l.cost_cents, 0) AS cost, o.source, e.name AS event_name
                    FROM order_line l
                    JOIN "order" o ON o.id = l.order_id
                    LEFT JOIN event e ON e.id = o.event_id
                    WHERE o.workspace_id = :workspace AND l.product_id = :product
                    ORDER BY l.id
                    SQL,
                $productId,
            ),
        );
    }

    public function supplies(Ulid $productId): array
    {
        return array_map(
            fn (array $row): ProductMovement => $this->movement($row, 'supply', '/orders/', SqlValue::string($row['reference'])),
            $this->rows(
                <<<'SQL'
                    SELECT o.id AS link_id, o.placed_at AS at, s.variant, -s.quantity AS quantity, s.cost_cents AS cost, o.reference
                    FROM order_supply s
                    JOIN "order" o ON o.id = s.order_id
                    WHERE o.workspace_id = :workspace AND s.product_id = :product
                    ORDER BY s.id
                    SQL,
                $productId,
            ),
        );
    }

    public function losses(Ulid $productId): array
    {
        return array_map(
            fn (array $row): ProductMovement => $this->movement($row, 'loss', '/events/', SqlValue::string($row['event_name'])),
            $this->rows(
                <<<'SQL'
                    SELECT c.event_id AS link_id, c.checked_at AS at, l.variant, -(l.expected::bigint - l.counted) AS quantity, l.loss_cost_cents AS cost, e.name AS event_name
                    FROM stock_check_line l
                    JOIN stock_check c ON c.id = l.check_id
                    JOIN event e ON e.id = c.event_id
                    WHERE c.workspace_id = :workspace AND l.product_id = :product AND l.expected > l.counted
                    ORDER BY l.id
                    SQL,
                $productId,
            ),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, Ulid $productId): array
    {
        return $this->connection->fetchAllAssociative($sql, [
            'workspace' => $this->workspace->current()->id()->toRfc4122(),
            'product' => $productId->toRfc4122(),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function movement(array $row, string $kind, string $linkPrefix, string $label): ProductMovement
    {
        $at = $this->connection->convertToPHPValue($row['at'], Types::DATETIMETZ_IMMUTABLE);
        \assert($at instanceof \DateTimeImmutable);

        return new ProductMovement(
            $at->format(\DateTimeInterface::ATOM),
            $kind,
            SqlValue::nullableString($row['variant']),
            SqlValue::int($row['quantity']),
            SqlValue::int($row['cost']),
            $linkPrefix.SqlValue::ulid($row['link_id']),
            $label,
        );
    }
}
