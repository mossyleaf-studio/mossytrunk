<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate;

use Symfony\Component\Uid\Ulid;

final readonly class ReplanOption
{
    public const string PLAIN_DAY = 'day';

    public function __construct(
        public string $choice,
        public ?Ulid $eventId,
        public ?string $event,
        public ?string $status,
        public bool $approximate,
        public \DateTimeImmutable $day,
        public \DateTimeImmutable $lastDay,
    ) {
    }

    /**
     * @return array{choice: string, event: ?string, status: ?string, approximate: bool, day: string}
     */
    public function view(): array
    {
        return ['choice' => $this->choice, 'event' => $this->event, 'status' => $this->status, 'approximate' => $this->approximate, 'day' => $this->day->format('Y-m-d')];
    }
}
