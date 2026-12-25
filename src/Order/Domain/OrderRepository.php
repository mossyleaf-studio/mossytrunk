<?php

declare(strict_types=1);

namespace App\Order\Domain;

use Symfony\Component\Uid\Ulid;

interface OrderRepository
{
    public function add(Order $order): void;

    public function remove(Order $order): void;

    public function get(Ulid $id): Order;

    public function getByReference(string $reference): Order;

    /**
     * @param list<Ulid> $ids
     *
     * @return list<Order>
     */
    public function getMany(array $ids): array;

    /**
     * @return list<Order>
     */
    public function mergeCandidatesOf(Order $order): array;

    /**
     * @return list<Order>
     */
    public function selling(Ulid $productId): array;

    /**
     * @return list<Order>
     */
    public function placedAt(Ulid $eventId): array;

    /**
     * @param list<Ulid> $productIds
     *
     * @return list<Order>
     */
    public function missingCostsOf(array $productIds): array;

    public function sells(Ulid $productId): bool;

    /**
     * @return list<Order>
     */
    public function using(Ulid $supplyId): array;

    /**
     * @return list<Order>
     */
    public function withRuleDiscounts(): array;
}
