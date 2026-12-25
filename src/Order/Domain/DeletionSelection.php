<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\TooManyOrdersDeleted;

final readonly class DeletionSelection
{
    public const int MAXIMUM = 1_000;

    /** @var list<string> */
    public array $orderIds;

    /**
     * @param list<string> $orderIds
     */
    public function __construct(array $orderIds)
    {
        $this->orderIds = array_values(array_unique(array_map(strtoupper(...), $orderIds)));
        if (\count($this->orderIds) > self::MAXIMUM) {
            throw new TooManyOrdersDeleted(self::MAXIMUM);
        }
    }
}
