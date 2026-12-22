<?php

declare(strict_types=1);

namespace App\Commission\Application\DeleteCustomer;

use App\Commission\Domain\CustomerRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteCustomerHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $customerId): void
    {
        $this->customers->remove($this->customers->get(Ulid::fromString($customerId)));
        $this->transaction->saveChanges();
    }
}
