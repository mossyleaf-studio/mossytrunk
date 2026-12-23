<?php

declare(strict_types=1);

namespace App\Design\Application;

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
        if (null === $design) {
            return null;
        }
        $collection = $design->collection();

        return new ProductDesign((string) $design->id(), $design->name(), null === $collection ? null : CollectionLabel::of($collection), $design->variants()->activeLabels());
    }

    /**
     * @param list<Ulid> $productIds
     *
     * @return array<string, list<string>>
     */
    public function variantsOf(array $productIds): array
    {
        $variants = [];
        foreach ($this->designs->declinedInto($productIds) as $design) {
            foreach ($design->productIds() as $productId) {
                $variants[(string) $productId] = $design->variants()->activeLabels();
            }
        }

        return $variants;
    }
}
