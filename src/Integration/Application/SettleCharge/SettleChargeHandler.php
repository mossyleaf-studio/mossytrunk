<?php

declare(strict_types=1);

namespace App\Integration\Application\SettleCharge;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Exception\ImportedSaleNotFound;
use App\Integration\Application\Exception\OrderNotImported;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportDiscountLabel;
use App\Order\Domain\ImportedSale;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Reloading;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;

final readonly class SettleChargeHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ConnectionOpening $opening,
        private ImportDiscountLabel $discountLabel,
        private AtomicChange $atomically,
        private Reloading $reloading,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $reference, bool $dryRun): ChargeSettlement
    {
        $order = $this->orders->getByReference($reference);
        $settlement = new ChargeSettlement($order->figures()->total()->subtract($order->billing()->shipping()), $this->charged($order));
        if (!$dryRun && !$settlement->matches()) {
            $this->atomically->apply(fn () => $this->settle($reference, $settlement->charged));
        }

        return $settlement;
    }

    private function settle(string $reference, Money $charged): void
    {
        $order = $this->orders->getByReference($reference);
        $this->reloading->reload($order);
        $order->discounts()->settleCharge($charged, $this->discountLabel->of($order->source()));
        $this->transaction->saveChanges();
    }

    private function charged(Order $order): Money
    {
        $imported = $order->importedSet()->items();
        if ([] === $imported) {
            throw new OrderNotImported($order->reference());
        }

        $opened = $this->opening->ofService($order->source());
        $sales = [];
        foreach ($opened->connector->sales($opened->credentials, $order->placedAt()->modify('-1 day')) as $sale) {
            if ($sale instanceof ExternalSale) {
                $sales[$sale->id] = $sale;
            }
        }

        return Money::sum(array_map(
            static fn (ImportedSale $each): Money => ($sales[$each->externalId()] ?? throw new ImportedSaleNotFound($opened->connector->describe()->label, $each->externalId()))->charged,
            $imported,
        ));
    }
}
