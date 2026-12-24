<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChannelPriceEntryPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'channel.invalid')]
        #[Assert\Ulid(message: 'channel.invalid')]
        public string $channelId = '',
        #[Assert\PositiveOrZero(message: 'channelPrice.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public ?int $price = null,
        public ?string $format = null,
    ) {
    }
}
