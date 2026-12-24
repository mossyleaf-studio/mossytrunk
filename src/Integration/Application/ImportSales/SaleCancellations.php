<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Order\Domain\ImportedOrders;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Stock\Application\SaleStock;

final readonly class SaleCancellations
{
    public function __construct(
        private ImportedOrders $orders,
        private OrderRepository $orderRepository,
        private SaleStock $stock,
    ) {
    }

    /**
     * @param array<array-key, ExternalSale> $sales
     */
    public function cancelImported(string $service, array $sales, SaleAttempts $attempts): int
    {
        $cancelled = [];
        foreach ($sales as $sale) {
            if (null !== $sale->cancelledAt) {
                $cancelled[$sale->id] = $sale->cancelledAt;
            }
        }

        $pending = [];
        foreach ($this->orders->importedAsOneOf($service, array_map(strval(...), array_keys($cancelled))) as $order) {
            $cancelledAt = self::cancelledAt($order, $cancelled);
            if (null !== $cancelledAt && !$order->lifecycle()->isRefunded()) {
                $pending[] = [$order->id(), self::salesOf($order, $sales), $cancelledAt];
            }
        }

        $count = 0;
        foreach ($pending as [$id, $concerned, $cancelledAt]) {
            if ($attempts->attempt($concerned, fn () => $this->cancel($this->orderRepository->get($id), $cancelledAt))) {
                ++$count;
            }
        }

        return $count;
    }

    public function cancel(Order $order, \DateTimeImmutable $cancelledAt): void
    {
        $order->cancel($cancelledAt);
        $this->stock->takeBack($order, $cancelledAt);
    }

    /**
     * @param array<array-key, \DateTimeImmutable> $cancelled
     */
    private static function cancelledAt(Order $order, array $cancelled): ?\DateTimeImmutable
    {
        $latest = null;
        foreach ($order->importedSet()->items() as $sale) {
            $cancelledAt = $cancelled[$sale->externalId()] ?? null;
            if (null === $cancelledAt) {
                return null;
            }
            $latest = max($latest, $cancelledAt);
        }

        return $latest;
    }

    /**
     * @param array<array-key, ExternalSale> $sales
     *
     * @return list<ExternalSale>
     */
    private static function salesOf(Order $order, array $sales): array
    {
        $found = [];
        foreach ($order->importedSet()->items() as $imported) {
            if (isset($sales[$imported->externalId()])) {
                $found[] = $sales[$imported->externalId()];
            }
        }

        return $found;
    }
}
