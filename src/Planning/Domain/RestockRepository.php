<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Symfony\Component\Uid\Ulid;

interface RestockRepository
{
    public function add(Restock $restock): void;

    public function remove(Restock $restock): void;

    public function get(Ulid $id): Restock;

    /**
     * @return list<Restock>
     */
    public function notPastOn(\DateTimeImmutable $today): array;

    /**
     * @return list<Restock>
     */
    public function ofEvent(Ulid $eventId): array;

    /**
     * @return list<Restock>
     */
    public function linkedTo(Ulid $supplierOrderId): array;
}
