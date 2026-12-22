<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use Symfony\Component\Uid\Ulid;

interface CustomerRepository
{
    public function add(Customer $customer): void;

    public function get(Ulid $id): Customer;

    public function remove(Customer $customer): void;

    /**
     * @return list<Customer>
     */
    public function all(): array;
}
