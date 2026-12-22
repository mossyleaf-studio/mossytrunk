<?php

declare(strict_types=1);

namespace App\Commission\Application\ListCommissions;

final readonly class ListCommissionsHandler
{
    public function __construct(private CommissionSummaries $summaries)
    {
    }

    /**
     * @return list<CommissionSummaryView>
     */
    public function __invoke(): array
    {
        return $this->summaries->list();
    }
}
