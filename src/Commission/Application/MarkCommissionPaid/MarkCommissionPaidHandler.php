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
        if ($paidOn < new \DateTimeImmutable('2000-01-01')) {
            throw new \LogicException('before the workshop existed');
        }
        $commission->markPaid($paidOn, $this->clock->now());
        $this->transaction->saveChanges();

        return $commission;
    }
}
