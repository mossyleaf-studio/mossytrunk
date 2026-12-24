<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\RequestedLine;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SupplyLinePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'supply.required')]
        #[Assert\Ulid(message: 'supply.required')]
        public string $supplyId = '',
        public ?string $variant = null,
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $quantity = 1,
    ) {
    }

    public function toLine(): RequestedLine
    {
        return new RequestedLine($this->supplyId, null === $this->variant || '' === trim($this->variant) ? null : $this->variant, $this->quantity);
    }
}
