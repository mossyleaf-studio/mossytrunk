<?php

declare(strict_types=1);

namespace App\Product\Application\AmendSellingPrice;

use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class AmendSellingPriceHandler
{
    public function __construct(
        private ProductRepository $products,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $changeId, int $priceCents, string $sinceDay): void
    {
        $this->products->get(Ulid::fromString($productId))->prices()->amend(
            Ulid::fromString($changeId),
            Money::cents($priceCents),
            BusinessTime::at($sinceDay),
            $this->clock->now(),
        );
        $this->transaction->saveChanges();
    }
}
