<?php

declare(strict_types=1);

namespace App\Product\Application\ListProductChoices;

final readonly class ListProductChoicesHandler
{
    public function __construct(private ProductChoices $choices)
    {
    }

    /**
     * @return list<ProductChoice>
     */
    public function __invoke(): array
    {
        return $this->choices->list();
    }
}
