<?php

declare(strict_types=1);

namespace App\Integration\Domain;

interface ServiceConnectionRepository
{
    public function add(ServiceConnection $connection): void;

    public function remove(ServiceConnection $connection): void;

    public function find(string $service): ?ServiceConnection;

    public function get(string $service): ServiceConnection;

    public function storedTokenExpiry(ServiceConnection $connection): ?\DateTimeImmutable;

    /**
     * @return list<ServiceConnection>
     */
    public function all(): array;
}
