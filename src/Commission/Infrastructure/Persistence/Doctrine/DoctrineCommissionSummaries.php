<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Application\ListCommissions\CommissionSummaries;
use App\Commission\Application\ListCommissions\CommissionSummaryView;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;

final readonly class DoctrineCommissionSummaries implements CommissionSummaries
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function list(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT c.id, c.date, c.title, c.paid_on, cu.name AS customer_name,
                    (SELECT SUM(l.quantity::bigint * l.unit_price_cents) FROM commission_line l WHERE l.commission_id = c.id) AS total_cents
                FROM commission c
                JOIN customer cu ON cu.id = c.customer_id
                WHERE c.workspace_id = :workspace
                ORDER BY c.date DESC, c.id DESC
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );

        return array_map(static fn (array $row): CommissionSummaryView => new CommissionSummaryView(
            (string) SqlValue::ulid($row['id']),
            SqlValue::string($row['date']),
            SqlValue::string($row['customer_name']),
            SqlValue::string($row['title']),
            SqlValue::int($row['total_cents']),
            SqlValue::nullableString($row['paid_on']),
        ), $rows);
    }
}
