<?php

declare(strict_types=1);

namespace App\Planning\Application\CancelRestock;

use App\Planning\Domain\RestockRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class CancelRestockHandler
{
    public function __construct(
        private RestockRepository $restocks,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $restockId): void
    {
        $this->restocks->remove($this->restocks->get(Ulid::fromString($restockId)));
        $this->transaction->saveChanges();
    }
}
