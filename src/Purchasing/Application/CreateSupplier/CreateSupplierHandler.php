<?php

declare(strict_types=1);

namespace App\Purchasing\Application\CreateSupplier;

use App\Purchasing\Application\SupplierAvailability;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;

final readonly class CreateSupplierHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private SupplierAvailability $availability,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateSupplier $command): Supplier
    {
        $this->availability->assertNameFree($command->name);

        $supplier = Supplier::create($this->workspace->current(), $command->name, $command->contact, $command->notes, $command->leadDays);
        $this->suppliers->add($supplier);
        $this->transaction->saveChanges();

        return $supplier;
    }
}
