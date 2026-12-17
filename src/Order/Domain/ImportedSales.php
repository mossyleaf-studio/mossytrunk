<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use Doctrine\Common\Collections\Collection;

final readonly class ImportedSales
{
    /**
     * @param Collection<int, ImportedSale> $sales
     */
    public function __construct(
        private Order $order,
        private Collection $sales,
    ) {
    }

    public function add(ImportedReceipt $receipt): void
    {
        $this->sales->add(new ImportedSale($this->order, $receipt->source, $receipt->externalId, $receipt->reference, $receipt->paymentMethod, $receipt->fee));
    }

    public function settleFee(string $source, string $externalId, Money $fee): void
    {
        if ($fee->isNegative()) {
            throw new NegativeAmount('payment_fee');
        }

        foreach ($this->sales as $sale) {
            if ($sale->isFrom($source, $externalId)) {
                $sale->settleFee($fee);
            }
        }
    }

    public function fees(): ?Money
    {
        $total = null;
        foreach ($this->sales as $sale) {
            $fee = $sale->fee();
            if (null === $fee) {
                return null;
            }
            $total = ($total ?? Money::zero())->add($fee);
        }

        return $total;
    }

    public function absorb(self $other): void
    {
        foreach ($other->all() as $sale) {
            $sale->joinOrder($this->order);
            $this->sales->add($sale);
        }
        $other->sales->clear();
    }

    /**
     * @return list<ImportedSale>
     */
    public function all(): array
    {
        return array_values($this->sales->toArray());
    }
}
