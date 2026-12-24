<?php

declare(strict_types=1);

namespace App\Stock\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Stock\Application\TakeStockCheck\CountedItem;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CountedItemPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'product.required')]
        #[Assert\Ulid(message: 'product.invalid')]
        public string $productId = '',
        public ?string $variant = null,
        #[Assert\PositiveOrZero(message: 'stockCheck.counted.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $counted = 0,
    ) {
    }

    public function toCountedItem(): CountedItem
    {
        return new CountedItem($this->productId, $this->variant, $this->counted);
    }
}
