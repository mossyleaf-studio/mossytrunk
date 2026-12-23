<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Rendition;
use Symfony\Component\Uid\Ulid;

final readonly class ProductDesigns
{
    public function __construct(private DesignRepository $designs)
    {
    }

    public function of(Ulid $productId): ?ProductDesign
    {
        $design = $this->designs->findByProduct($productId);

        return null === $design ? null : self::view($design, $productId);
    }

    /**
     * @param list<Ulid> $productIds
     *
     * @return array<string, ProductDesign>
     */
    public function ofProducts(array $productIds): array
    {
        $byProduct = [];
        foreach ($this->designs->declinedInto($productIds) as $design) {
            foreach ($design->productIds() as $productId) {
                $byProduct[(string) $productId] = self::view($design, $productId);
            }
        }

        return $byProduct;
    }

    private static function view(Design $design, Ulid $productId): ProductDesign
    {
        $collection = $design->collection();
        $rendition = array_find($design->renditions(), static fn (Rendition $rendition): bool => true === $rendition->productId()?->equals($productId));

        return new ProductDesign((string) $design->id(), $design->name(), null === $collection ? null : CollectionLabel::of($collection), $design->variants()->activeLabels(), null === $rendition ? null : (string) $rendition->format()->id());
    }
}
