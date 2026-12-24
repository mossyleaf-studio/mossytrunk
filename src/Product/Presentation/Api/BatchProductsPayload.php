<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\BatchUpdateProducts\BatchUpdateProducts;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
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
        #[BoundedList(Limit::SELECTION, [new Assert\All([new Assert\Ulid()])])]
        public array $productIds = [],
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public ?int $sellingPrice = null,
        public bool $changeCategory = false,
        #[Assert\Ulid(message: 'category.invalid')]
        public ?string $categoryId = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\NotBlank(message: 'variant.blank')])])]
        public array $addVariants = [],
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $removeVariants = [],
        #[Assert\PositiveOrZero(message: 'product.lowStock.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public ?int $lowStockThreshold = null,
        #[Assert\Valid]
        public ?BatchChannelPricePayload $channelPrice = null,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $priceSince = null,
        public ?string $priceFormat = null,
    ) {
    }

    #[Assert\Callback]
    public function requireCategoryWhenChanged(ExecutionContextInterface $context): void
    {
        if ($this->changeCategory && (null === $this->categoryId || '' === trim($this->categoryId))) {
            $context->buildViolation('category.required')->atPath('categoryId')->addViolation();
        }
    }

    #[Assert\Callback]
    public function limitWrites(ExecutionContextInterface $context): void
    {
        if (\count($this->productIds) * (\count($this->addVariants) + \count($this->removeVariants)) > Limit::BULK_WRITES) {
            $context->buildViolation('bulk.tooLarge')->setParameter('{{ limit }}', (string) Limit::BULK_WRITES)->atPath([] === $this->addVariants ? 'removeVariants' : 'addVariants')->addViolation();
        }
    }

    public function toCommand(): BatchUpdateProducts
    {
        return new BatchUpdateProducts($this->productIds, $this->sellingPrice, $this->changeCategory, $this->categoryId, $this->addVariants, $this->removeVariants, $this->lowStockThreshold, $this->channelPrice?->toChange(), null === $this->priceSince || '' === $this->priceSince ? null : $this->priceSince, $this->priceFormat);
    }
}
