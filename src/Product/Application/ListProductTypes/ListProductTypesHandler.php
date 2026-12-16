<?php

declare(strict_types=1);

namespace App\Product\Application\ListProductTypes;

use App\Product\Domain\ProductTypeRepository;

final readonly class ListProductTypesHandler
{
    public function __construct(private ProductTypeRepository $types)
    {
    }

    /**
     * @return list<ProductTypeView>
     */
    public function __invoke(): array
    {
        return array_map(ProductTypeView::fromType(...), $this->types->all());
    }
}
