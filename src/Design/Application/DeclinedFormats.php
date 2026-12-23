<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Product\Application\CategoryFormats;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class DeclinedFormats
{
    public function __construct(private FormatRepository $formats, private CategoryFormats $categoryFormats)
    {
    }

    public function of(string $formatId, Product $product): Format
    {
        $format = $this->formats->get(Ulid::fromString($formatId));
        $category = $format->category();
        $this->categoryFormats->gaining($category, static fn (): array => $category->offerVariants(VariantLabel::formatsOf($product->variants(), $product->category()->variants())));

        return $format;
    }
}
