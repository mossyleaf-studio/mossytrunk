<?php

declare(strict_types=1);

namespace App\Commission\Application\UpdateCommission;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\CustomerRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateCommissionHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CustomerRepository $customers,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateCommission $command): Commission
    {
        $commission = $this->commissions->get(Ulid::fromString($command->commissionId));
        $customer = $this->customers->get(Ulid::fromString($command->customerId));
        $commission->describe($customer, $command->title, $command->date, $command->note, $command->items);
        $this->transaction->saveChanges();

        return $commission;
    }
}
