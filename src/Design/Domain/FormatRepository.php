<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Product\Domain\Category;
use Symfony\Component\Uid\Ulid;

interface FormatRepository
{
    public function add(Format $entity): void;

    public function remove(Format $format): void;

    public function get(Ulid $id): Format;

    public function findByName(string $name): ?Format;

    /**
     * @return list<Format>
     */
    public function ofCategory(Category $category): array;

    /**
     * @return list<Format>
     */
    public function all(): array;

    /**
     * @return array<string, Ulid>
     */
    public function idsByProduct(): array;
}
