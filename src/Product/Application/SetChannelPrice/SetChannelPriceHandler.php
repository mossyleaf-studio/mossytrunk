<?php

declare(strict_types=1);

namespace App\Product\Application\SetChannelPrice;

use App\Product\Application\ChannelPricing;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class SetChannelPriceHandler
{
    public function __construct(
        private ProductRepository $products,
        private ChannelPricing $pricing,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $channelId, ?int $priceCents, ?string $format = null): void
    {
        $this->pricing->assign($this->products->get(Ulid::fromString($productId)), [$format ?? '' => [$channelId => $priceCents]]);
        $this->transaction->saveChanges();
    }
}
