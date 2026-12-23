<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class ChannelPricePayload
{
    public function __construct(
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        public ?int $price = null,
        public bool $custom = false,
        public ?string $format = null,
    ) {
    }

    #[Assert\Callback]
    public function requireAPriceOfItsOwn(ExecutionContextInterface $context): void
    {
        if ($this->custom && null === $this->price) {
            $context->buildViolation('sellingPrice.required')->atPath('price')->addViolation();
        }
    }
}
