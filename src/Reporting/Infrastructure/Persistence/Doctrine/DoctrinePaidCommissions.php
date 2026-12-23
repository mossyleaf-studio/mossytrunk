<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Reporting\Application\PaidCommissions;
use App\Reporting\Domain\CommissionTotals;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;

final readonly class DoctrinePaidCommissions implements PaidCommissions
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function totalsByMonth(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT to_char(c.paid_on, 'YYYY-MM') AS month, COUNT(DISTINCT c.id) AS commissions, SUM(l.quantity::bigint * l.unit_price_cents) AS total_cents
                FROM commission c
                JOIN commission_line l ON l.commission_id = c.id
                WHERE c.workspace_id = :workspace AND c.paid_on IS NOT NULL
                GROUP BY month
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );

        $totals = [];
        foreach ($rows as $row) {
            $totals[SqlValue::string($row['month'])] = new CommissionTotals(SqlValue::int($row['commissions']), Money::cents(SqlValue::int($row['total_cents'])));
        }

        return $totals;
    }
}
