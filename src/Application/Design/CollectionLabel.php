<?php

declare(strict_types=1);

namespace App\Application\Design;

use App\Domain\Design\DesignCollection;

final readonly class CollectionLabel
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }

    public static function of(DesignCollection $collection): self
    {
        return new self((string) $collection->id(), $collection->name());
    }
}
