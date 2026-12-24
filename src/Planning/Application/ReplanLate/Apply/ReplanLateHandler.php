<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate\Apply;

use App\Planning\Application\ReplanLate\LateReplanning;
use App\Shared\Application\Transaction;

final readonly class ReplanLateHandler
{
    public function __construct(
        private LateReplanning $replanning,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param array<string, ?string> $choices the event or plain day chosen, by release id
     */
    public function __invoke(array $choices): void
    {
        foreach ($this->replanning->of($choices) as $replan) {
            $replan->apply();
        }
        $this->transaction->saveChanges();
    }
}
