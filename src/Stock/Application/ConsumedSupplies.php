<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Shared\Domain\Money;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ConsumedSupplies
{
    public function __construct(private StockCheckRepository $checks)
    {
    }

    /**
     * @return array<string, Money>
     */
    public function byEvent(): array
    {
        $consumed = [];
        foreach ($this->checks->consumingSupplies() as $check) {
            $event = (string) $check->eventId();
            $consumed[$event] = ($consumed[$event] ?? Money::zero())->add($check->consumedSupplies());
        }

        return $consumed;
    }

    public function atEvent(Ulid $eventId): Money
    {
        return Money::sum(array_map(static fn (StockCheck $check): Money => $check->consumedSupplies(), $this->checks->ofEvent($eventId)));
    }
}
