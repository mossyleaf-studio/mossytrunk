<?php

declare(strict_types=1);

namespace App\Application\Product\MoveVariant;

use App\Application\Integration\Connectors;
use App\Application\Integration\ImportDiscountLabel;
use App\Application\Integration\LinePrices;
use App\Domain\Order\Order;
use App\Domain\Product\Product;
use App\Domain\Sales\SalesChannelRepository;
use App\Domain\Shared\ItemKey;
use App\Domain\Shared\Money;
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
        $to = $target->sellableOn($channel?->id(), $targetVariant, $order->placedAt());
        $from = new ItemKey($productId, $variant);
        if (null !== $unitCost) {
            $order->fillMissingCosts($from, $unitCost);
        }
        $label = $this->raisedPricesDiscount($order);
        if (null !== $label) {
            $order->raisePricesTo($from, $to->sellingPrice, $label);
        }
        $order->moveSales($from, $to);
    }

    private function raisedPricesDiscount(Order $order): ?string
    {
        if (!$this->connectors->has($order->source()) || LinePrices::MayBeDiscounted !== $this->connectors->get($order->source())->describe()->linePrices) {
            return null;
        }

        return $this->discountLabel->of($order->source());
    }
}
