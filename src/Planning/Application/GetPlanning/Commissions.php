<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Planning\Domain\AgendaCommission;

/**
 * @phpstan-import-type CommissionItem from PlanningView
 */
final readonly class Commissions
{
    /**
     * @param array<string, CommissionItem> $items  by commission id, in order of start
     * @param list<AgendaCommission>        $agenda
     */
    public function __construct(public array $items, public array $agenda)
    {
    }
}
