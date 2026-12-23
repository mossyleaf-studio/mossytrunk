<?php

declare(strict_types=1);

namespace App\Product\Application\RecordSellingPrice;

use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class RecordSellingPriceHandler
{
    public function __construct(
        private ProductRepository $products,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, int $priceCents, string $sinceDay, ?string $format = null): void
    {
        $this->products->get(Ulid::fromString($productId))->prices()->record(
            Money::cents($priceCents),
            BusinessTime::at($sinceDay),
            $this->clock->now(),
            $format,
        );
        $this->transaction->saveChanges();
    }
}
