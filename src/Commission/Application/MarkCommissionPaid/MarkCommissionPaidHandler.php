<?php

declare(strict_types=1);

namespace App\Commission\Application\MarkCommissionPaid;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class MarkCommissionPaidHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $commissionId, \DateTimeImmutable $paidOn): Commission
    {
        $commission = $this->commissions->get(Ulid::fromString($commissionId));
        $now = $this->clock->now();
        $commission->markPaid($paidOn, $now);
        $this->transaction->saveChanges();

        return $this->commissions->get($commission->id());
    }
}
