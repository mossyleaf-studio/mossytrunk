<?php

declare(strict_types=1);

namespace App\Planning\Application\TickReleaseStep;

use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class TickReleaseStepHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $releaseId, string $step, bool $done): void
    {
        $this->releases->get(Ulid::fromString($releaseId))->tick($step, $done);
        $this->transaction->saveChanges();
    }
}
