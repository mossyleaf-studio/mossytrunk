<?php

declare(strict_types=1);

namespace App\Discount\Presentation\Api;

use App\Shared\Domain\DiscountActionKind;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DiscountActionPayload
{
    public function __construct(
        #[Assert\Choice(callback: [self::class, 'kinds'], message: 'discount.action.invalid')]
        public string $kind = 'fixedPrice',
        #[Assert\Positive(message: 'discount.action.value.positive')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $value = 0,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_column(DiscountActionKind::cases(), 'value');
    }
}
