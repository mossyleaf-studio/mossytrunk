<?php

declare(strict_types=1);

namespace App\Product\Application\SuggestCategoryCode;

use App\Product\Domain\CategoryCodeGenerator;

final readonly class SuggestCategoryCodeHandler
{
    public function __construct(private CategoryCodeGenerator $codes)
    {
    }

    public function __invoke(string $name): string
    {
        return $this->codes->generate($name);
    }
}
