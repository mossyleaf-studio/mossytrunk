<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Integration\Application\Connectors;
use App\Integration\Application\ImportDiscountLabel;
use App\Integration\Application\LinePrices;
use App\Order\Domain\Order;
use App\Product\Domain\Product;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class MovedSales
{
    public function __construct(
        private Connectors $connectors,
        private ImportDiscountLabel $discountLabel,
        private SalesChannelRepository $channels,
    ) {
    }

    public function move(Order $order, Ulid $productId, ?string $variant, Product $target, ?string $targetVariant, ?Money $unitCost): void
    {
        $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());
        $to = $target->prices()->sellableOn($channel?->id(), $targetVariant, $order->placedAt());
        $from = new ItemKey($productId, $variant);
        if (null !== $unitCost) {
            $order->lineSet()->fillMissingCosts($from, $unitCost);
        }
        $label = $this->raisedPricesDiscount($order);
        if (null !== $label) {
            $order->discounts()->raisePrices($from, $to->sellingPrice, $label);
        }
        $order->discounts()->moveSales($from, $to);
    }

    private function raisedPricesDiscount(Order $order): ?string
    {
        if (!$this->connectors->has($order->source()) || LinePrices::MayBeDiscounted !== $this->connectors->get($order->source())->describe()->linePrices) {
            return null;
        }

        return $this->discountLabel->of($order->source());
    }
}
