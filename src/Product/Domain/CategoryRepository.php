<?php

declare(strict_types=1);

namespace App\Product\Domain;

use Symfony\Component\Uid\Ulid;

interface CategoryRepository
{
    public function add(Category $category): void;

    public function remove(Category $category): void;

    public function get(Ulid $id): Category;

    public function findByName(string $name): ?Category;

    public function codeExists(string $code): bool;

    /**
     * @return list<Category>
     */
    public function all(): array;
}
