<?php

declare(strict_types=1);

namespace App\Planning\Application\TickReleaseStep;

use App\Planning\Application\TickedDays;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class TickReleaseStepHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private TickedDays $tickedDays,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $releaseId, string $step, bool $done): void
    {
        $release = $this->releases->get(Ulid::fromString($releaseId));
        $release->tick($step, $done);
        if ($done) {
            $this->tickedDays->keep($release);
        }
        $this->transaction->saveChanges();
    }
}
