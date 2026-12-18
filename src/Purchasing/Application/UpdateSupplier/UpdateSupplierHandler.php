<?php

declare(strict_types=1);

namespace App\Purchasing\Application\UpdateSupplier;

use App\Purchasing\Application\SupplierAvailability;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateSupplierHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private SupplierAvailability $availability,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateSupplier $command): Supplier
    {
        $supplier = $this->suppliers->get(Ulid::fromString($command->supplierId));
        $this->availability->assertNameFree($command->name, $supplier);

        $supplier->describe($command->name, $command->contact, $command->notes, $command->leadDays);
        $this->transaction->saveChanges();

        return $supplier;
    }
}
