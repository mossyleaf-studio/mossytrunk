<?php

declare(strict_types=1);

namespace App\Purchasing\Application\ListSuppliers;

use App\Purchasing\Application\SupplierView;
use App\Purchasing\Domain\SupplierRepository;

final readonly class ListSuppliersHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
    ) {
    }

    /**
     * @return list<SupplierView>
     */
    public function __invoke(): array
    {
        return array_map(SupplierView::of(...), $this->suppliers->all());
    }
}
