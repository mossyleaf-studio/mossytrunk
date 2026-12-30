<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\ConfirmingApproximateDates;
use App\Event\Domain\Exception\NotAWholeMonth;
use App\Shared\Domain\DateRange;

final readonly class EventTerms
{
    public EventApplication $application;

    public function __construct(
        public DateRange $period,
        public EventStatus $status = EventStatus::Confirmed,
        public bool $approximate = false,
        ?EventApplication $application = null,
        public ?\DateTimeImmutable $today = null,
    ) {
        if ($approximate && EventStatus::Confirmed === $status) {
            throw new ConfirmingApproximateDates();
        }
        if ($approximate && !self::isWholeMonth($period)) {
            throw new NotAWholeMonth();
        }

        $this->application = ($application ?? EventApplication::of())->within($period->end());
    }

    public function isConfirmed(): bool
    {
        return EventStatus::Confirmed === $this->status;
    }

    private static function isWholeMonth(DateRange $period): bool
    {
        return '01' === $period->start()->format('d')
            && $period->end()->format('Y-m-d') === $period->start()->format('Y-m-t');
    }
}
