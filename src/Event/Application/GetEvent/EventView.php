<?php

declare(strict_types=1);

namespace App\Event\Application\GetEvent;

use App\Event\Application\ExpenseShareRow;
use App\Event\Domain\Donation;
use App\Event\Domain\Event;
use App\Event\Domain\EventTiming;
use App\Event\Domain\ExpenseShare;
use App\Event\Domain\ExpenseShares;

final readonly class EventView
{
    /**
     * @param list<array{id: string, label: string, amount: int, fullAmount: int, sharedBy: int, sharedOverEvents: int|null, sharedUntil: string|null, own: bool, originId: string, originName: string}> $expenses
     * @param list<array{id: string, label: ?string, amount: int}>                                                                                                                                       $donations
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $location,
        public string $startDate,
        public string $endDate,
        public array $expenses,
        public int $expensesTotal,
        public string $timing,
        public array $donations,
        public int $donationsTotal,
        public ?int $readyDaysBefore,
        public string $readyBy,
        public string $status,
        public bool $approximate,
        public ?string $opensOn,
        public string $closing,
        public ?string $closesOn,
        public ?string $applicationLink,
        public ?string $sentOn,
        public int $priority,
        public ?int $attendance,
        public ?string $notes,
    ) {
    }

    public static function fromEvent(Event $event, EventTiming $timing, ExpenseShares $shares, string $readyBy): self
    {
        return new self(
            (string) $event->id(),
            $event->name(),
            $event->location(),
            $event->period()->start()->format('Y-m-d'),
            $event->period()->end()->format('Y-m-d'),
            array_map(static fn (ExpenseShare $share): array => ExpenseShareRow::of($share, $event), $shares->of($event)),
            $shares->totalOf($event)->amount(),
            $timing->value,
            array_map(static fn (Donation $donation): array => ['id' => (string) $donation->id(), 'label' => $donation->label(), 'amount' => $donation->amount()->amount()], $event->donations()),
            $event->donationsTotal()->amount(),
            $event->readyDaysBefore(),
            $readyBy,
            $event->status()->value,
            $event->isApproximate(),
            $event->application()->opensOn()?->format('Y-m-d'),
            $event->application()->closing()->value,
            $event->application()->closesOn()?->format('Y-m-d'),
            $event->application()->link(),
            $event->sentOn()?->format('Y-m-d'),
            $event->assessment()->priority,
            $event->assessment()->attendance,
            $event->assessment()->notes,
        );
    }
}
