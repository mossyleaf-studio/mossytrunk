<?php

declare(strict_types=1);

namespace App\Planning\Application\CancelRelease;

use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class CancelReleaseHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $releaseId): void
    {
        $this->releases->remove($this->releases->get(Ulid::fromString($releaseId)));
        $this->transaction->saveChanges();
    }
}
