<?php

declare(strict_types=1);

namespace App\Sales\Application\OfferSupplies;

use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class OfferSuppliesHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string> $supplyIds
     */
    public function __invoke(string $channelId, array $supplyIds): void
    {
        $this->channels->get(Ulid::fromString($channelId))->offerSupplies(array_map(fn (string $id): Product => $this->products->get(Ulid::fromString($id)), array_values(array_unique($supplyIds))));
        $this->transaction->saveChanges();
    }
}
