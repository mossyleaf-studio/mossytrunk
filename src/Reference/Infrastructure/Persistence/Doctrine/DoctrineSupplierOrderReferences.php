<?php

declare(strict_types=1);

namespace App\Reference\Infrastructure\Persistence\Doctrine;

use App\Purchasing\Domain\SupplierOrder;
use App\Reference\Domain\ReferenceKind;

final readonly class DoctrineSupplierOrderReferences extends DoctrineReferencedItems
{
    public function kind(): ReferenceKind
    {
        return ReferenceKind::SupplierOrder;
    }

    protected function entity(): string
    {
        return SupplierOrder::class;
    }

    protected function momentField(): string
    {
        return 'orderedOn';
    }
}
