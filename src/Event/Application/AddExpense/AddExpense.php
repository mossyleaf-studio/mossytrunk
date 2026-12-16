<?php

declare(strict_types=1);

namespace App\Event\Application\AddExpense;

final readonly class AddExpense
{
    public function __construct(
        public string $eventId,
        public string $label,
        public int $amountCents,
        public ?int $sharedOverEvents = null,
        public ?\DateTimeImmutable $sharedUntil = null,
    ) {
    }
}
