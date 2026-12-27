<?php

declare(strict_types=1);

namespace App\Product\Application\ListProductChoices;

interface ProductChoices
{
    /**
     * @return list<ProductChoice> sorted by category, then name
     */
    public function list(): array;
}
