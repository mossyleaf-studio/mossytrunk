<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\ExternalLine;
use App\Shared\Infrastructure\Http\Json;

final class EtsyCatalogueMapper
{
    /**
     * @param array<string, mixed> $listing
     *
     * @return list<ExternalLine>
     */
    public function lines(array $listing): array
    {
        $listingId = Json::string($listing['listing_id'] ?? '');
        $title = trim(Json::string($listing['title'] ?? ''));
        $products = self::activeProducts(Json::object($listing['inventory'] ?? []));
        if ('' === $listingId || '' === $title) {
            return [];
        }

        return array_map(static function (array $product) use ($listingId, $title): ExternalLine {
            $sku = trim(Json::string($product['sku'] ?? ''));

            return new ExternalLine($listingId, $title, EtsyMoney::of(Json::objects($product['offerings'] ?? [])[0]['price'] ?? []), 1, self::variation($product), sku: '' === $sku ? null : $sku);
        }, $products);
    }

    /**
     * @param array<string, mixed> $inventory
     *
     * @return list<array<string, mixed>>
     */
    public static function activeProducts(array $inventory): array
    {
        return array_values(array_filter(Json::objects($inventory['products'] ?? []), static fn (array $product): bool => true !== ($product['is_deleted'] ?? false)));
    }

    /**
     * @param array<string, mixed> $product
     */
    public static function variation(array $product): ?string
    {
        $values = [];
        foreach (Json::objects($product['property_values'] ?? []) as $property) {
            foreach (\is_array($property['values'] ?? null) ? $property['values'] : [] as $value) {
                $value = trim(Json::string($value));
                if ('' !== $value) {
                    $values[] = $value;
                }
            }
        }

        return [] === $values ? null : implode(' / ', $values);
    }
}
