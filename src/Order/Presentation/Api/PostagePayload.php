<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PostagePayload
{
    public function __construct(
        #[Assert\PositiveOrZero(message: 'postage.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $postage = 0,
    ) {
    }
}
