<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Domain\Currency;
use App\Purchasing\Domain\ExchangeRate;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class SupplierOrderPayload
{
    public const string REVISION = 'revision';

    /**
     * @param list<PurchaseLinePayload> $lines
     */
    public function __construct(
        #[Assert\NotBlank(message: 'supplier.required')]
        #[Assert\Ulid(message: 'supplier.invalid')]
        public string $supplierId = '',
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $orderedOn = '',
        #[Assert\Count(min: 1, minMessage: 'products.atLeastOne')]
        #[BoundedList(Limit::PURCHASE_LINES)]
        public array $lines = [],
        #[Assert\PositiveOrZero(message: 'supplierOrder.discount.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $discount = 0,
        #[Assert\PositiveOrZero(message: 'supplierOrder.deliveryFees.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $deliveryFees = 0,
        #[Assert\Length(max: 100)]
        public ?string $supplierReference = null,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $receivedOn = null,
        #[Assert\Choice(choices: ['EUR', 'USD'], message: 'supplierOrder.currency.invalid')]
        public string $currency = 'EUR',
        #[Assert\Positive(message: 'supplierOrder.exchangeRate.positive')]
        #[Assert\LessThanOrEqual(Limit::EXCHANGE_RATE, message: 'supplierOrder.exchangeRate.tooLarge')]
        public float $exchangeRate = 1.0,
        #[Assert\Ulid(message: 'restock.invalid')]
        public ?string $restockId = null,
    ) {
    }

    #[Assert\Callback(groups: [self::REVISION])]
    public function requireReceivedQuantities(ExecutionContextInterface $context): void
    {
        if (null === $this->receivedOn || '' === $this->receivedOn || \count($this->lines) > Limit::PURCHASE_LINES) {
            return;
        }
        foreach ($this->lines as $index => $line) {
            if (null === $line->received) {
                $context->buildViolation('supplierOrder.received.required')->atPath(sprintf('lines[%d].received', $index))->addViolation();
            }
        }
    }

    public function toDraft(): SupplierOrderDraft
    {
        return new SupplierOrderDraft(
            $this->supplierId,
            BusinessTime::at($this->orderedOn),
            array_map(static fn (PurchaseLinePayload $line): PurchaseLine => $line->toLine(), $this->lines),
            $this->discount,
            $this->deliveryFees,
            $this->supplierReference,
            null === $this->receivedOn || '' === $this->receivedOn ? null : BusinessTime::at($this->receivedOn.' 12:00'),
            Currency::from($this->currency),
            (int) round($this->exchangeRate * ExchangeRate::PAR),
            $this->restockId,
        );
    }
}
