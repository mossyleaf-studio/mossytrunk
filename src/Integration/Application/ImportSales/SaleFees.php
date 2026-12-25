<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Order\Domain\ImportedOrders;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use Symfony\Component\Uid\Ulid;

final readonly class SaleFees
{
    public function __construct(
        private ImportedOrders $orders,
        private OrderRepository $orderRepository,
        private ReportedFeeLabel $feeLabel,
    ) {
    }

    /**
     * @param array<array-key, ExternalSale> $sales
     */
    public function settleImported(string $service, array $sales, SaleAttempts $attempts): int
    {
        $pending = [];
        foreach ($this->orders->awaitingSaleFees($service) as $order) {
            $reported = self::reported($order, $service, $sales);
            if ([] !== $reported) {
                $pending[] = [$order->id(), $reported];
            }
        }

        $updated = 0;
        foreach ($pending as [$id, $reported]) {
            if ($attempts->attempt($reported, fn () => $this->settle($id, $service, $reported))) {
                ++$updated;
            }
        }

        return $updated;
    }

    /**
     * @param array<array-key, ExternalSale> $sales
     *
     * @return list<ExternalSale>
     */
    private static function reported(Order $order, string $service, array $sales): array
    {
        $reported = [];
        foreach ($order->importedSet()->items() as $imported) {
            $sale = $sales[$imported->externalId()] ?? null;
            if (null !== $sale?->fee && null === $imported->fee() && $imported->isFrom($service, $imported->externalId())) {
                $reported[] = $sale;
            }
        }

        return $reported;
    }

    /**
     * @param list<ExternalSale> $sales
     */
    private function settle(Ulid $id, string $service, array $sales): void
    {
        $order = $this->orderRepository->get($id);
        foreach ($sales as $sale) {
            if (null !== $sale->fee) {
                $order->settleSaleFee($service, $sale->id, $sale->fee, $this->feeLabel->of($service));
            }
        }
    }
}
