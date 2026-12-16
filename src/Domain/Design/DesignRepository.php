<?php

declare(strict_types=1);

namespace App\Domain\Design;

use App\Domain\Product\ProductType;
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
    public function usingType(ProductType $type): array;

    public function countDeclinedOn(Gabarit $gabarit): int;

    public function countInCollection(DesignCollection $collection): int;

    /**
     * @return list<Design>
     */
    public function all(): array;
}
