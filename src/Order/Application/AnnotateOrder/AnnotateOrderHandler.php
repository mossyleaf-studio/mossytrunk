<?php

declare(strict_types=1);

namespace App\Order\Application\AnnotateOrder;

use App\Order\Domain\OrderRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class AnnotateOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, ?string $note): void
    {
        $this->orders->get(Ulid::fromString($orderId))->annotate($note);
        $this->transaction->saveChanges();
    }
}
