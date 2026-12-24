<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Preview;

final readonly class CommissionWorkPreview
{
    /**
     * @param list<array{kind: string, id: string, name: string, from: string, to: string}> $moved
     * @param list<array{kind: string, id: string, name: string, event: string}>            $tight
     */
    public function __construct(
        public int|float $plannedDays,
        public string $start,
        public string $end,
        public bool $afterDelivery,
        public array $moved,
        public array $tight,
    ) {
    }
}
