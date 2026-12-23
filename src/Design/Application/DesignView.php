<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Design\Domain\Rendition;

final readonly class DesignView
{
    /**
     * @param array{id: string, name: string}|null                                                                                                                                                                                     $collection
     * @param list<string>                                                                                                                                                                                                             $variants
     * @param list<string>                                                                                                                                                                                                             $archivedVariants
     * @param list<array{id: string, category: array{id: string, name: string, prefixesNames: bool}, productName: string, displayName: string, sellingPrice: int, formats: list<array{name: string, price: int}>, productId: ?string}> $renditions
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $notes,
        public string $status,
        public bool $current,
        public bool $readyToValidate,
        public ?array $collection,
        public ?string $validatedAt,
        public array $variants,
        public array $archivedVariants,
        public array $renditions,
    ) {
    }

    public static function of(Design $design): self
    {
        return new self(
            (string) $design->id(),
            $design->name(),
            $design->notes(),
            $design->status()->value,
            $design->isCurrent(),
            $design->isReadyToValidate(),
            null === $design->collection() ? null : ['id' => (string) $design->collection()->id(), 'name' => $design->collection()->name()],
            $design->validatedAt()?->format(\DateTimeInterface::ATOM),
            $design->variants()->labels(),
            $design->variants()->archivedLabels(),
            array_map(self::rendition(...), $design->renditions()),
        );
    }

    /**
     * @return array{id: string, category: array{id: string, name: string, prefixesNames: bool}, productName: string, displayName: string, sellingPrice: int, formats: list<array{name: string, price: int}>, productId: ?string}
     */
    private static function rendition(Rendition $rendition): array
    {
        $prices = $rendition->prices();

        return [
            'id' => (string) $rendition->id(),
            'category' => [
                'id' => (string) $rendition->category()->id(),
                'name' => $rendition->category()->name(),
                'prefixesNames' => $rendition->category()->prefixesNames(),
            ],
            'productName' => $rendition->productName(),
            'displayName' => $rendition->displayName(),
            'sellingPrice' => min($prices ?: [0]),
            'formats' => array_map(static fn (string $format): array => ['name' => $format, 'price' => $prices[$format]], $rendition->formats()),
            'productId' => null === $rendition->productId() ? null : (string) $rendition->productId(),
        ];
    }
}
