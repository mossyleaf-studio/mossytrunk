<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Domain\ExternalItem;
use App\Product\Domain\Sku;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;

final readonly class ExternalLine
{
    private const int NAME_MAX_LENGTH = 255;
    private const int VARIANT_MAX_LENGTH = 1000;
    private const int CATEGORY_MAX_LENGTH = 100;
    private const int PRODUCT_ID_MAX_LENGTH = 26;

    public string $itemKey;

    public string $externalRef;

    public string $name;

    public ?string $variant;

    public ?string $category;

    public ?string $sku;

    public ?string $productId;

    public function __construct(
        string $externalRef,
        string $name,
        public Money $unitPrice,
        public int $quantity,
        ?string $variant = null,
        ?string $category = null,
        ?string $sku = null,
        ?string $productId = null,
    ) {
        $externalRef = mb_scrub($externalRef);
        $variant = null === $variant ? null : mb_scrub($variant);
        $variant = OptionalText::of(null === $variant ? null : preg_replace('/\p{Cc}/u', ' ', $variant) ?? $variant);

        $this->itemKey = ExternalItem::keyOf($externalRef, $variant);
        $this->externalRef = mb_substr($externalRef, 0, ExternalItem::TEXT_MAX_LENGTH);
        $this->name = self::cut($name, self::NAME_MAX_LENGTH) ?? '';
        $this->variant = self::cut($variant, self::VARIANT_MAX_LENGTH);
        $this->category = self::cut($category, self::CATEGORY_MAX_LENGTH);
        $this->sku = self::whole($sku, Sku::MAX_LENGTH);
        $this->productId = self::whole($productId, self::PRODUCT_ID_MAX_LENGTH);
    }

    private static function cut(?string $text, int $limit): ?string
    {
        $text = OptionalText::of(null === $text ? null : mb_scrub($text));

        return null === $text ? null : rtrim(mb_substr($text, 0, $limit));
    }

    private static function whole(?string $text, int $limit): ?string
    {
        $text = null === $text ? null : mb_scrub($text);

        return null === $text || mb_strlen($text) > $limit ? null : $text;
    }
}
