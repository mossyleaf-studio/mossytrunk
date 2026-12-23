<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Domain\CommissionItem;
use App\Shared\Domain\Money;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CommissionLinePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'commission.line.name.required', normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        public int $quantity = 1,
        #[Assert\NotNull(message: 'commission.line.unitPrice.required')]
        #[Assert\PositiveOrZero(message: 'commission.line.unitPrice.negative')]
        public ?int $unitPrice = null,
        #[Assert\Length(max: 2000)]
        public ?string $details = null,
    ) {
    }

    public function toItem(): CommissionItem
    {
        return new CommissionItem($this->name, $this->quantity, Money::cents($this->unitPrice ?? 0), $this->details);
    }
}
