<?php

declare(strict_types=1);

namespace App\Commission\Application\CreateCustomer;

use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;

final readonly class CreateCustomerHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateCustomer $command): Customer
    {
        $customer = Customer::create($this->workspace->current(), $command->kind, $command->name, $command->contact, $command->address, $command->business);
        $this->customers->add($customer);
        $this->transaction->saveChanges();

        return $customer;
    }
}
