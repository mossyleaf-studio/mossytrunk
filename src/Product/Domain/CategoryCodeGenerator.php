<?php

declare(strict_types=1);

namespace App\Product\Domain;

final readonly class CategoryCodeGenerator
{
    public function __construct(private CategoryRepository $categories)
    {
    }

    public function generate(string $name): string
    {
        $base = Category::codeFor($name);
        $code = $base;
        for ($i = 2; $this->categories->codeExists($code); ++$i) {
            $code = $base.$i;
        }

        return $code;
    }
}
