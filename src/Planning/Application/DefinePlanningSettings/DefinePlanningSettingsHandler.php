<?php

declare(strict_types=1);

namespace App\Planning\Application\DefinePlanningSettings;

use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\PlanningSettingsRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;

final readonly class DefinePlanningSettingsHandler
{
    public function __construct(
        private PlanningSettingsRepository $settings,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(DefinePlanningSettings $command): void
    {
        $settings = $this->settings->current();
        if (null === $settings) {
            $settings = PlanningSettings::of($this->workspace->current());
            $this->settings->add($settings);
        }
        $settings->define($command->steps, $command->readyDaysBefore, $command->restDay, $command->commissionMargin);
        $this->transaction->saveChanges();
    }
}
