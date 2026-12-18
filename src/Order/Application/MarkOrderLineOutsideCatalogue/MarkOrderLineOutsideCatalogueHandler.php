<?php

declare(strict_types=1);

namespace App\Order\Application\MarkOrderLineOutsideCatalogue;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class MarkOrderLineOutsideCatalogueHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(MarkOrderLineOutsideCatalogue $command): void
    {
        $this->orders->get(Ulid::fromString($command->orderId))->lineSet()->markOutsideCatalogue(Ulid::fromString($command->lineId));
        $this->transaction->saveChanges();
    }
}
