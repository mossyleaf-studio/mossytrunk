<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DonationPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $label = null,
        #[Assert\Positive(message: 'donation.amount.positive')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $amount = 0,
    ) {
    }
}
