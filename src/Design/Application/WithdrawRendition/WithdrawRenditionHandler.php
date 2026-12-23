<?php

declare(strict_types=1);

namespace App\Design\Application\WithdrawRendition;

use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawRenditionHandler
{
    public function __construct(
        private DesignRepository $designs,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $renditionId): void
    {
        $this->designs->get(Ulid::fromString($designId))->withdraw(Ulid::fromString($renditionId), $this->clock->now());
        $this->transaction->saveChanges();
    }
}
