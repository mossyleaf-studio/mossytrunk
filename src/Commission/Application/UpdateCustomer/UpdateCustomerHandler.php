<?php

declare(strict_types=1);

namespace App\Commission\Application\UpdateCustomer;

use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateCustomerHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateCustomer $command): Customer
    {
        $customer = $this->customers->get(Ulid::fromString($command->customerId));
        $customer->describe($command->kind, $command->name, $command->contact, $command->address, $command->business);
        $this->transaction->saveChanges();

        return $customer;
    }
}
