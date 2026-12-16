<?php

declare(strict_types=1);

namespace App\Domain\Order;

interface ImportedOrders
{
    /**
     * @param list<string> $externalIds
     *
     * @return list<string>
     */
    public function importedExternalIds(string $source, array $externalIds): array;

    public function latestImportedPlacedAt(string $source): ?\DateTimeImmutable;

    /**
     * @return list<Order>
     */
    public function awaitingSaleFees(string $source): array;

    /**
     * @param list<string> $externalIds
     *
     * @return list<Order>
     */
    public function importedAsOneOf(string $source, array $externalIds): array;
}
