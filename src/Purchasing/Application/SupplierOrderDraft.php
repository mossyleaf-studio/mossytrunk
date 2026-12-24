<?php

declare(strict_types=1);

namespace App\Purchasing\Application;

use App\Purchasing\Domain\Currency;
use App\Purchasing\Domain\Exception\ReceptionOnNewSupplierOrder;
use App\Purchasing\Domain\ExchangeRate;

final readonly class SupplierOrderDraft
{
    /**
     * @param list<PurchaseLine> $lines
     */
    public function __construct(
        public string $supplierId,
        public \DateTimeImmutable $orderedOn,
        public array $lines,
        public int $discountCents = 0,
        public int $deliveryFeesCents = 0,
        public ?string $supplierReference = null,
        public ?\DateTimeImmutable $receivedOn = null,
        public Currency $currency = Currency::Euro,
        public int $exchangeRateMicros = ExchangeRate::PAR,
        public ?string $restockId = null,
    ) {
    }

    public function requireNoReception(): void
    {
        if (null !== $this->receivedOn || array_any($this->lines, static fn (PurchaseLine $line): bool => null !== $line->received)) {
            throw new ReceptionOnNewSupplierOrder();
        }
    }
}
