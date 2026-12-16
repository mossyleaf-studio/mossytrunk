<?php

declare(strict_types=1);

namespace App\Application\Design;

use App\Domain\Design\DesignRepository;
use App\Domain\Design\Gabarit;
use App\Domain\Design\GabaritRepository;
use App\Domain\Product\ProductType;

final readonly class TypeDesigns
{
    public function __construct(
        private GabaritRepository $gabarits,
        private DesignRepository $designs,
    ) {
    }

    public function gabaritCount(ProductType $type): int
    {
        return \count($this->gabarits->ofType($type));
    }

    public function variantRenamed(ProductType $type, string $from, string $to): void
    {
        foreach ($this->gabarits->ofType($type) as $gabarit) {
            $gabarit->renameVariant($from, $to);
        }
        foreach ($this->designs->usingType($type) as $design) {
            $design->renameVariant($type, $from, $to);
        }
    }

    public function usesVariant(ProductType $type, string $variant): bool
    {
        return array_any($this->gabarits->ofType($type), static fn (Gabarit $gabarit): bool => $gabarit->usesVariant($variant))
            || array_any($this->designs->usingType($type), static fn ($design): bool => $design->usesVariant($type, $variant));
    }
}
