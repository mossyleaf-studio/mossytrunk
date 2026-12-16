<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use Symfony\Component\Uid\Ulid;

interface SupplierRepository
{
    public function add(Supplier $supplier): void;

    public function get(Ulid $id): Supplier;

    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, Supplier>
     */
    public function findByIds(array $ids): array;

    public function findByName(string $name): ?Supplier;

    /**
     * @return list<Supplier>
     */
    public function all(): array;
}
