<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\CategoryAlreadyExists;
use App\Product\Domain\Exception\CategoryCodeAlreadyUsed;

final readonly class CategoryAvailability
{
    public function __construct(private CategoryRepository $categories)
    {
    }

    public function assertNameFree(string $name, ?Category $owner = null): void
    {
        $holder = $this->categories->findByName($name);
        if (null !== $holder && (null === $owner || !$holder->id()->equals($owner->id()))) {
            throw new CategoryAlreadyExists(trim($name));
        }
    }

    public function assertCodeFree(string $code, ?Category $owner = null): void
    {
        if ($code !== $owner?->code() && $this->categories->codeExists($code)) {
            throw new CategoryCodeAlreadyUsed($code);
        }
    }
}
