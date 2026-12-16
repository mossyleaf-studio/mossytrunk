<?php

declare(strict_types=1);

namespace App\Application\Design;

use App\Domain\Design\DesignCollectionRepository;

final readonly class ProductCollections
{
    public function __construct(private DesignCollectionRepository $collections)
    {
    }

    /**
     * @return array<string, CollectionLabel>
     */
    public function byProduct(): array
    {
        return array_map(CollectionLabel::of(...), $this->collections->byProduct());
    }
}
