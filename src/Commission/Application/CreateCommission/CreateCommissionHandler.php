<?php

declare(strict_types=1);

namespace App\Commission\Application\CreateCommission;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\CustomerRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Symfony\Component\Uid\Ulid;

final readonly class CreateCommissionHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CustomerRepository $customers,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateCommission $command): Commission
    {
        $customer = $this->customers->get(Ulid::fromString($command->customerId));
        $commission = Commission::create($this->workspace->current(), $customer, $command->title, $command->date, $command->note, $command->items);
        $this->commissions->add($commission);
        $this->transaction->saveChanges();

        return $commission;
    }
}
