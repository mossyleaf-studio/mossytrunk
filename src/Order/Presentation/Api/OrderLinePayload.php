<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\RequestedLine;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrderLinePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'product.required')]
        #[Assert\Ulid(message: 'product.invalid')]
        public string $productId = '',
        public ?string $variant = null,
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $quantity = 1,
    ) {
    }

    public function toRequestedLine(): RequestedLine
    {
        return new RequestedLine($this->productId, $this->variant, $this->quantity);
    }
}
