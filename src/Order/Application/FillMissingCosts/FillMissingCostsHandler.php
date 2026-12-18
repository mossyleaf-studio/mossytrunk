<?php

declare(strict_types=1);

namespace App\Order\Application\FillMissingCosts;

use App\Order\Application\MissingCosts;
use App\Shared\Application\Transaction;
use App\Stock\Domain\StockRepository;

final readonly class FillMissingCostsHandler
{
    public function __construct(
        private StockRepository $stock,
        private MissingCosts $missingCosts,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(): int
    {
        $filled = $this->missingCosts->fill($this->stock->all());
        $this->transaction->saveChanges();

        return $filled;
    }
}
