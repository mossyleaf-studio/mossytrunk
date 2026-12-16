<?php

declare(strict_types=1);

namespace App\Reference\Infrastructure\Persistence\Doctrine;

use App\Product\Domain\Product;
use App\Reference\Domain\ReferenceKind;

final readonly class DoctrineProductReferences extends DoctrineReferencedItems
{
    public function kind(): ReferenceKind
    {
        return ReferenceKind::Product;
    }

    protected function entity(): string
    {
        return Product::class;
    }

    protected function momentField(): string
    {
        return 'createdAt';
    }
}
