<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Api;

use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChannelCostPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'channelCost.label.required')]
        #[Assert\Length(max: 100)]
        public string $label = '',
        #[Assert\Choice(callback: [self::class, 'kinds'], message: 'channelCost.kind.invalid')]
        public string $kind = 'fixed',
        #[Assert\NotNull(message: 'channelCost.amount.required')]
        #[Assert\PositiveOrZero(message: 'channelCost.amount.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public ?int $amount = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_column(ChannelCostKind::cases(), 'value');
    }

    public function kind(): ChannelCostKind
    {
        return ChannelCostKind::from($this->kind);
    }
}
