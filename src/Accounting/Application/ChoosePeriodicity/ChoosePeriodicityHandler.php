<?php

declare(strict_types=1);

namespace App\Accounting\Application\ChoosePeriodicity;

use App\Identity\Domain\WorkspaceRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DeclarationPeriodicity;

final readonly class ChoosePeriodicityHandler
{
    public function __construct(
        private WorkspaceContext $workspace,
        private WorkspaceRepository $workspaces,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(DeclarationPeriodicity $periodicity): void
    {
        $this->workspaces->get($this->workspace->current()->id())->declareEvery($periodicity);
        $this->transaction->saveChanges();
    }
}
