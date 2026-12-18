<?php

declare(strict_types=1);

namespace App\Stock\Application;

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
}
