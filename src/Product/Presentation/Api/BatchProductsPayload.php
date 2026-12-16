<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class BatchProductsPayload
{
    /**
     * @param list<string> $productIds
     * @param list<string> $addVariants
     * @param list<string> $removeVariants
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'products.selectAtLeastOne')]
        #[Assert\All([new Assert\Ulid()])]
        public array $productIds = [],
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        public ?int $sellingPrice = null,
        public bool $changeType = false,
        #[Assert\Ulid(message: 'productType.invalid')]
        public ?string $typeId = null,
        #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank')])]
        public array $addVariants = [],
        #[Assert\All([new Assert\Type('string')])]
        public array $removeVariants = [],
        #[Assert\PositiveOrZero(message: 'product.lowStock.negative')]
        public ?int $lowStockThreshold = null,
        #[Assert\Valid]
        public ?BatchChannelPricePayload $channelPrice = null,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $priceSince = null,
    ) {
    }

    #[Assert\Callback]
    public function requireTypeWhenChanged(ExecutionContextInterface $context): void
    {
        if ($this->changeType && (null === $this->typeId || '' === trim($this->typeId))) {
            $context->buildViolation('productType.required')->atPath('typeId')->addViolation();
        }
    }

    public function toCommand(): BatchUpdateProducts
    {
        return new BatchUpdateProducts($this->productIds, $this->sellingPrice, $this->changeType, $this->typeId, $this->addVariants, $this->removeVariants, $this->lowStockThreshold, $this->channelPrice?->toChange(), null === $this->priceSince || '' === $this->priceSince ? null : $this->priceSince);
    }
}
