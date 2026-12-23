<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Design\Application\ProductDesigns;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\VariantNotInDesign;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class OfferedVariants
{
    public function __construct(private ProductDesigns $designs)
    {
    }

    /**
     * @param list<string> $variants
     *
     * @return list<string>
     */
    public function offer(Category $category, array $variants): array
    {
        return array_map($category->offerVariant(...), $variants);
    }

    public function add(Product $product, string $variant): void
    {
        $product->addVariant($product->category()->offerVariant($variant));
    }

    /**
     * @param list<string> $variants
     */
    public function replace(Product $product, Category $category, array $variants): void
    {
        $this->assertTickable([$product], $variants);
        $category->unarchiveVariants(array_values(array_filter($variants, static fn (string $variant): bool => null === $product->variantNamed($variant))));
        $product->replaceVariants(array_map($category->offerVariant(...), $variants));
    }

    /**
     * @param list<Product> $products
     * @param list<string>  $variants
     */
    public function assertTickable(array $products, array $variants): void
    {
        $designs = [] === $variants ? [] : $this->designs->ofProducts(array_map(static fn (Product $product): Ulid => $product->id(), $products));
        foreach ($products as $product) {
            $design = $designs[(string) $product->id()] ?? null;
            if (null === $design) {
                continue;
            }
            foreach ($variants as $variant) {
                if (null === $product->variantNamed($variant) && null === VariantLabel::find($design->variants, $variant)) {
                    throw new VariantNotInDesign(trim($variant), $design->name);
                }
            }
        }
    }

    public function classify(Product $product, Category $category): void
    {
        $this->offer($category, $product->variants());
        $product->classify($category);
    }
}
