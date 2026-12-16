<?php

declare(strict_types=1);

namespace App\Stock\Presentation\Api;

use App\Stock\Application\Restock\Restock;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RestockPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'product.required')]
        #[Assert\Ulid(message: 'product.invalid')]
        public string $productId = '',
        public ?string $variant = null,
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        public int $quantity = 1,
        #[Assert\NotNull(message: 'pricePaid.required')]
        #[Assert\PositiveOrZero(message: 'pricePaid.negative')]
        public ?int $totalPaid = null,
    ) {
    }

    public function toCommand(): Restock
    {
        return new Restock($this->productId, $this->variant, $this->quantity, (int) $this->totalPaid);
    }
}
