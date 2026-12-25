<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\MoveVariant\MoveVariant;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class MoveVariantPayload
{
    public function __construct(
        public ?string $variant = null,
        #[Assert\Ulid(message: 'product.invalid')]
        public ?string $targetProductId = null,
        #[Assert\Length(max: 255)]
        public ?string $newProductName = null,
        #[Assert\Length(max: 255)]
        public ?string $targetVariant = null,
    ) {
    }

    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        if ((null !== $this->targetProductId) === (null !== $this->newProductName && '' !== trim($this->newProductName))) {
            $context->buildViolation('variant.move.target.required')->atPath(null === $this->newProductName ? 'targetProductId' : 'newProductName')->addViolation();
        }
    }

    public function toCommand(string $productId): MoveVariant
    {
        return new MoveVariant($productId, $this->variant, $this->targetProductId, $this->newProductName, $this->targetVariant);
    }
}
