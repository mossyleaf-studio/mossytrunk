<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use Symfony\Component\Uid\Ulid;

interface SupplierOrderRepository
{
    public function add(SupplierOrder $order): void;

    public function remove(SupplierOrder $order): void;

    public function get(Ulid $id): SupplierOrder;

    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, SupplierOrder>
     */
    public function findByIds(array $ids): array;

    /**
     * @return list<SupplierOrder>
     */
    public function all(): array;

    /**
     * @return list<SupplierOrder>
     */
    public function listing(Ulid $productId): array;
}
