<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SellingPricePayload
{
    public function __construct(
        #[Assert\NotNull(message: 'sellingPrice.required')]
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        public ?int $price = null,
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $since = '',
        public ?string $format = null,
    ) {
    }
}
