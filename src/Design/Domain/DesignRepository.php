<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Product\Domain\Category;
use Symfony\Component\Uid\Ulid;

interface DesignRepository
{
    public function add(Design $entity): void;

    public function get(Ulid $id): Design;

    public function remove(Design $design): void;

    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, Design>
     */
    public function findByIds(array $ids): array;

    public function findByProduct(Ulid $productId): ?Design;

    /**
     * @return list<Design>
     */
    public function inCollection(Ulid $collectionId): array;

    /**
     * @return list<Design>
     */
    public function usingCategory(Category $category): array;

    /**
     * @param list<Ulid> $productIds
     *
     * @return list<Design>
     */
    public function declinedInto(array $productIds): array;

    /**
     * @param list<Ulid> $collectionIds
     *
     * @return array<string, int>
     */
    public function countInCollections(array $collectionIds): array;

    /**
     * @return list<Design>
     */
    public function all(): array;
}
