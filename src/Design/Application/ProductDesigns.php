<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ProductDesigns
{
    public function __construct(private DesignRepository $designs)
    {
    }

    public function of(Ulid $productId): ?ProductDesign
    {
        $design = $this->designs->findByProduct($productId);

        return null === $design ? null : self::view($design);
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
            $view = self::view($design);
            foreach ($design->productIds() as $productId) {
                $byProduct[(string) $productId] = $view;
            }
        }

        return $byProduct;
    }

    private static function view(Design $design): ProductDesign
    {
        $collection = $design->collection();

        return new ProductDesign((string) $design->id(), $design->name(), null === $collection ? null : CollectionLabel::of($collection), $design->variants()->activeLabels());
    }
}
