<?php

declare(strict_types=1);

namespace App\Commission\Application\DeleteCustomer;

use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\CustomerRepository;
use App\Commission\Domain\Exception\CustomerHasCommissions;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteCustomerHandler
{
    public function __construct(
        private CustomerRepository $customers,
        private CommissionRepository $commissions,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $customerId): void
    {
        $customer = $this->customers->get(Ulid::fromString($customerId));
        if ($this->commissions->existsFor($customer)) {
            throw new CustomerHasCommissions();
        }
        $this->customers->remove($customer);
        $this->transaction->saveChanges();
    }
}
