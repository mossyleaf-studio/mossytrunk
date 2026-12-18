<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Product\Domain\Product;
use App\Stock\Domain\ProductStockSetting;
use App\Stock\Domain\ProductStockSettingRepository;
use Symfony\Component\Uid\Ulid;

final readonly class LowStockThresholds
{
    public function __construct(private ProductStockSettingRepository $settings)
    {
    }

    /**
     * @return array<string, int>
     */
    public function byProduct(): array
    {
        return array_map(static fn (ProductStockSetting $setting): int => $setting->lowStockThreshold(), $this->settings->byProduct());
    }

    public function of(Ulid $productId): int
    {
        $setting = $this->settings->ofProducts([$productId])[(string) $productId] ?? null;

        return $setting?->lowStockThreshold() ?? ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD;
    }

    /**
     * @param list<Product> $products
     */
    public function alertBelow(array $products, int $threshold): void
    {
        $known = $this->settings->ofProducts(array_map(static fn (Product $product): Ulid => $product->id(), $products));
        foreach ($products as $product) {
            $setting = $known[(string) $product->id()] ?? null;
            if (null === $setting) {
                $this->settings->add(ProductStockSetting::for($product->workspace(), $product->id(), $threshold));
            } else {
                $setting->alertBelow($threshold);
            }
        }
    }
}
