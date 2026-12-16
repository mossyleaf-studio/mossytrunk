<?php

declare(strict_types=1);

namespace App\Purchasing\Application;

use App\Purchasing\Domain\Exception\SupplierAlreadyExists;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierRepository;

final readonly class SupplierAvailability
{
    public function __construct(private SupplierRepository $suppliers)
    {
    }

    public function assertNameFree(string $name, ?Supplier $owner = null): void
    {
        $namesake = $this->suppliers->findByName($name);
        if (null !== $namesake && $namesake !== $owner) {
            throw new SupplierAlreadyExists($namesake->name());
        }
    }
}
