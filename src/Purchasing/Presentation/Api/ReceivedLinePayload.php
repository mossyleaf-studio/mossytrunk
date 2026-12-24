<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReceivedLinePayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Ulid]
        public string $lineId = '',
        #[Assert\PositiveOrZero(message: 'supplierOrder.received.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $received = 0,
    ) {
    }
}
