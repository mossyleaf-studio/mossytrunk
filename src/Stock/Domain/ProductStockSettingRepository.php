<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use Symfony\Component\Uid\Ulid;

interface ProductStockSettingRepository
{
    public function add(ProductStockSetting $setting): void;

    /**
     * @param list<Ulid> $productIds
     *
     * @return array<string, ProductStockSetting>
     */
    public function ofProducts(array $productIds): array;

    /**
     * @return array<string, ProductStockSetting>
     */
    public function byProduct(): array;
}
