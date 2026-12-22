<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use Symfony\Component\Uid\Ulid;

interface CommissionRepository
{
    public function add(Commission $commission): void;

    public function get(Ulid $id): Commission;

    public function remove(Commission $commission): void;

    public function existsFor(Customer $customer): bool;
}
