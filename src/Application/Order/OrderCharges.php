<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Application\Integration\Connectors;
use App\Application\Translator;
use App\Domain\Order\ChannelChargePolicy;
use App\Domain\Order\Order;
use App\Domain\Sales\SalesChannelRepository;
use App\Domain\Shared\OrderCharge;

final readonly class OrderCharges implements ChannelChargePolicy
{
    public function __construct(
        private Connectors $connectors,
        private Translator $translator,
        private SalesChannelRepository $channels,
    ) {
    }

    public function chargesOn(Order $order): array
    {
        $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());
        $charges = null === $channel ? [] : $channel->chargesOn($order->total());

        return [...$charges, ...$this->reportedFees($order)];
    }

    /**
     * @return list<OrderCharge>
     */
    private function reportedFees(Order $order): array
    {
        $fees = $order->saleFees();
        if (null === $fees || $fees->isZero()) {
            return [];
        }

        $service = $this->connectors->get($order->source())->describe()->label;

        return [new OrderCharge($this->translator->trans('import.fee', ['service' => $service]), $fees)];
    }
}
