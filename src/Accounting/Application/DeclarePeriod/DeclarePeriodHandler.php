<?php

declare(strict_types=1);

namespace App\Accounting\Application\DeclarePeriod;

use App\Accounting\Application\PeriodTurnover;
use App\Accounting\Domain\DeclarationPeriod;
use App\Accounting\Domain\UrssafDeclaration;
use App\Accounting\Domain\UrssafDeclarationRepository;
use App\Reporting\Application\SalesLedger;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;

final readonly class DeclarePeriodHandler
{
    public function __construct(
        private SalesLedger $sales,
        private UrssafDeclarationRepository $declarations,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $periodKey): void
    {
        $period = DeclarationPeriod::fromKey($periodKey);
        $turnover = PeriodTurnover::of($period, $this->sales->totalsByMonth())->turnover;
        $previous = $this->declarations->find($period->key());
        if (null === $previous) {
            $this->declarations->add(UrssafDeclaration::record($this->workspace->current(), $period, $turnover, $this->clock->now()));
        } else {
            $previous->declare($turnover, $this->clock->now());
        }
        $this->transaction->saveChanges();
    }
}
