<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\Sku;
use Symfony\Component\Uid\Ulid;

final class CatalogueIndex
{
    private bool $loaded = false;

    /** @var array<string, Product> */
    private array $byDisplayName = [];

    /** @var array<string, Product> */
    private array $byCategoryAndName = [];

    /** @var array<string, Product|null> */
    private array $byOwnName = [];

    /** @var array<string, Product|null> */
    private array $byReference = [];

    public function __construct(private readonly ProductRepository $products)
    {
    }

    public function find(string $name, ?string $category): ?Product
    {
        return $this->named($name, $category) ?? $this->namedWithoutCategory($name);
    }

    public function named(string $displayName, ?string $category = null): ?Product
    {
        $this->load();
        $product = $this->byDisplayName[mb_strtolower(trim($displayName))] ?? null;
        if (null !== $product || null === $category || '' === trim($category)) {
            return $product;
        }

        return $this->byCategoryAndName[self::typedKey(trim($category), self::withoutPrefix(trim($displayName), trim($category)))] ?? null;
    }

    public function namedWithoutCategory(string $name): ?Product
    {
        $this->load();

        return $this->byOwnName[mb_strtolower(trim($name))] ?? null;
    }

    public function withReference(string $reference): ?Product
    {
        $reference = trim($reference);
        if ('' === $reference) {
            return null;
        }
        if (!\array_key_exists($reference, $this->byReference)) {
            $product = $this->products->findByReference($reference);
            $this->byReference[$reference] = true === $product?->isSupply() ? null : $product;
        }

        return $this->byReference[$reference];
    }

    /**
     * @return array{Product, ?string}|null
     */
    public function withVariantSku(string $sku): ?array
    {
        for ($dash = mb_strrpos($sku, Sku::SEPARATOR); false !== $dash && $dash > 0; $dash = mb_strrpos(mb_substr($sku, 0, $dash), Sku::SEPARATOR)) {
            $product = $this->withReference(mb_substr($sku, 0, $dash));
            $suffix = mb_substr($sku, $dash + 1);
            $known = $product?->variantNamed($suffix);
            if (null !== $product && (null !== $known || $product->wasSoldAs($suffix))) {
                return [$product, $known];
            }
        }

        return null;
    }

    public function withId(Ulid $id): ?Product
    {
        return $this->products->find($id);
    }

    public function register(Product $product): void
    {
        $this->load();
        $this->byDisplayName[mb_strtolower($product->displayName())] = $product;
        $this->byCategoryAndName[self::typedKey($product->category()->name(), $product->name())] ??= $product;
        $this->byOwnName = self::withOwnName($this->byOwnName, $product);
    }

    public static function withoutPrefix(string $name, string $categoryName): string
    {
        $prefix = $categoryName.' ';
        if (0 === mb_stripos($name, $prefix) && '' !== trim(mb_substr($name, mb_strlen($prefix)))) {
            return trim(mb_substr($name, mb_strlen($prefix)));
        }

        return $name;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;
        foreach ($this->products->articles() as $product) {
            $this->byDisplayName[mb_strtolower($product->displayName())] ??= $product;
            $this->byCategoryAndName[self::typedKey($product->category()->name(), $product->name())] ??= $product;
            $this->byOwnName = self::withOwnName($this->byOwnName, $product);
        }
    }

    /**
     * @param array<string, Product|null> $index
     *
     * @return array<string, Product|null>
     */
    private static function withOwnName(array $index, Product $product): array
    {
        $key = mb_strtolower(trim($product->name()));
        $index[$key] = \array_key_exists($key, $index) && $index[$key] !== $product ? null : $product;

        return $index;
    }

    private static function typedKey(string $categoryName, string $name): string
    {
        return mb_strtolower(trim($categoryName))."\n".mb_strtolower(trim($name));
    }
}
