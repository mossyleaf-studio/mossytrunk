<?php

declare(strict_types=1);

namespace App\Accounting\Infrastructure\Persistence\Doctrine;

use App\Accounting\Application\CommissionReceipt;
use App\Accounting\Application\CommissionReceipts;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;

final readonly class DoctrineCommissionReceipts implements CommissionReceipts
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function ofWorkspace(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT c.id, c.title, c.date, c.paid_on, cu.name AS customer_name,
                    (SELECT SUM(l.quantity::bigint * l.unit_price_cents) FROM commission_line l WHERE l.commission_id = c.id) AS total_cents
                FROM commission c
                JOIN customer cu ON cu.id = c.customer_id
                WHERE c.workspace_id = :workspace
                ORDER BY c.paid_on, c.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );

        return array_map(static fn (array $row): CommissionReceipt => new CommissionReceipt(
            (string) SqlValue::ulid($row['id']),
            SqlValue::string($row['title']),
            SqlValue::string($row['customer_name']),
            SqlValue::string($row['date']),
            SqlValue::nullableString($row['paid_on']),
            SqlValue::int($row['total_cents']),
        ), $rows);
    }
}
