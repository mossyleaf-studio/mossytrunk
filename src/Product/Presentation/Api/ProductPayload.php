<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Domain\ProductKind;
use App\Shared\Domain\Limit;
use App\Shared\Domain\Reference;
use App\Shared\Presentation\Validation\BoundedList;
use App\Stock\Domain\ProductStockSetting;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class ProductPayload
{
    /**
     * @param list<string>                   $variants
     * @param list<ChannelPriceEntryPayload> $channelPrices
     * @param array<string, ?int>            $formatPrices
     */
    public function __construct(
        #[Assert\NotBlank(message: 'name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public ?int $sellingPrice = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank')]), new Assert\Unique(message: 'variant.duplicate')])]
        public array $variants = [],
        #[Assert\NotBlank(message: 'category.required')]
        #[Assert\Ulid(message: 'category.invalid')]
        public ?string $categoryId = null,
        #[Assert\PositiveOrZero(message: 'product.lowStock.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $lowStockThreshold = ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD,
        #[Assert\Length(max: Reference::MAX_LENGTH, maxMessage: 'product.reference.tooLong')]
        public ?string $reference = null,
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $channelPrices = [],
        #[Assert\Choice(callback: [self::class, 'kinds'], message: 'product.kind.invalid')]
        public string $kind = 'article',
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('int'), new Assert\PositiveOrZero(message: 'sellingPrice.negative'), new Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')])])]
        public array $formatPrices = [],
    ) {
    }

    #[Assert\Callback]
    public function requireASellingPriceForAnArticle(ExecutionContextInterface $context): void
    {
        if (ProductKind::Supply !== ProductKind::tryFrom($this->kind) && null === $this->sellingPrice && [] === $this->formatPrices) {
            $context->buildViolation('sellingPrice.required')->atPath('sellingPrice')->addViolation();
        }
        foreach (ProductKind::Supply === ProductKind::tryFrom($this->kind) || \count($this->formatPrices) > Limit::LIST_ENTRIES ? [] : array_keys($this->formatPrices, null, true) as $format) {
            $context->buildViolation('sellingPrice.required')->atPath(\sprintf('formatPrices[%s]', $format))->addViolation();
        }
    }

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_column(ProductKind::cases(), 'value');
    }

    public function kind(): ProductKind
    {
        return ProductKind::from($this->kind);
    }

    /**
     * @return array<string, int>
     */
    public function formatPrices(): array
    {
        return array_filter($this->formatPrices, is_int(...));
    }

    /**
     * @return array<string, array<string, ?int>>
     */
    public function pricesByChannel(): array
    {
        $prices = [];
        foreach ($this->channelPrices as $entry) {
            $prices[$entry->format ?? ''][$entry->channelId] = $entry->price;
        }

        return $prices;
    }
}
