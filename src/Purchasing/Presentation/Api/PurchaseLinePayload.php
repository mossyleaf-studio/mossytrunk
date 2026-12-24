<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Purchasing\Application\PurchaseLine;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PurchaseLinePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'product.required')]
        #[Assert\Ulid(message: 'product.invalid')]
        public string $productId = '',
        public ?string $variant = null,
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $quantity = 1,
        #[Assert\NotNull(message: 'pricePaid.required')]
        #[Assert\PositiveOrZero(message: 'pricePaid.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public ?int $totalPrice = null,
        #[Assert\PositiveOrZero(message: 'supplierOrder.received.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public ?int $received = null,
        #[Assert\Length(max: 100)]
        public ?string $group = null,
    ) {
    }

    public function toLine(): PurchaseLine
    {
        return new PurchaseLine($this->productId, $this->variant, $this->quantity, (int) $this->totalPrice, $this->received, $this->group);
    }
}
