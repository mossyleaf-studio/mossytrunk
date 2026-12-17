<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Shared\Domain\ItemKey;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawalUndoing
{
    public function __construct(
        private StockCheckRepository $checks,
    ) {
    }

    /**
     * @param list<StockCheck> $eventChecks
     */
    public function __invoke(StockItem $stock, ItemKey $key, Ulid $movementId, int $quantity, int $explained, array $eventChecks): void
    {
        $restored = 0;
        foreach ($eventChecks as $check) {
            $restored += $check->unexplain($key, $explained - $restored);
        }
        $given = $quantity - $restored;
        if ($given > 0 && !$this->checks->countedAfter($movementId, $key)) {
            $stock->cancelWithdrawal($given);
        }
    }
}
