<?php

declare(strict_types=1);

namespace App\Application\Design;

use App\Domain\Design\DesignRepository;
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

        return new ProductDesign((string) $design->id(), $design->name(), null === $collection ? null : CollectionLabel::of($collection));
    }
}
