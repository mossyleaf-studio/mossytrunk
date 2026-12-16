<?php

declare(strict_types=1);

namespace App\Reference\Infrastructure\Persistence\Doctrine;

use App\Order\Domain\Order;
use App\Reference\Domain\ReferenceKind;

final readonly class DoctrineOrderReferences extends DoctrineReferencedItems
{
    public function kind(): ReferenceKind
    {
        return ReferenceKind::Order;
    }

    protected function entity(): string
    {
        return Order::class;
    }

    protected function momentField(): string
    {
        return 'placedAt';
    }
}
