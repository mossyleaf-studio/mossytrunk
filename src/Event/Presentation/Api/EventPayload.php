<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Event\Domain\ApplicationClosing;
use App\Event\Domain\EventStatus;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class EventPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\NotBlank(message: 'event.location.required')]
        #[Assert\Length(max: 255)]
        public string $location = '',
        #[Assert\NotBlank(message: 'date.start.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $startDate = '',
        #[Assert\NotBlank(message: 'date.end.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $endDate = '',
        #[Assert\LessThanOrEqual(Limit::DAYS, message: 'count.tooLarge')]
        public ?int $readyDaysBefore = null,
        #[Assert\Choice(callback: [self::class, 'statuses'], message: 'event.status.invalid')]
        public string $status = EventStatus::Confirmed->value,
        public bool $approximate = false,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $opensOn = null,
        #[Assert\Choice(callback: [self::class, 'closings'], message: 'event.closing.invalid')]
        public string $closing = ApplicationClosing::NotAnnounced->value,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $closesOn = null,
        #[Assert\Length(max: 2048)]
        public ?string $applicationLink = null,
        #[Assert\Type('int', message: 'number.whole')]
        #[Assert\PositiveOrZero(message: 'number.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'number.tooLarge')]
        public int|float|null $priority = null,
        #[Assert\Type('int', message: 'number.whole')]
        #[Assert\PositiveOrZero(message: 'number.negative')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'number.tooLarge')]
        public int|float|null $attendance = null,
        #[Assert\Length(max: Limit::NOTES, maxMessage: 'event.notes.tooLong')]
        public ?string $notes = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function statuses(): array
    {
        return array_column(EventStatus::cases(), 'value');
    }

    /**
     * @return list<string>
     */
    public static function closings(): array
    {
        return array_column(ApplicationClosing::cases(), 'value');
    }

    public function priority(): int
    {
        return \is_int($this->priority) ? $this->priority : 0;
    }

    public function attendance(): ?int
    {
        return \is_int($this->attendance) ? $this->attendance : null;
    }

    public function status(): EventStatus
    {
        return EventStatus::from($this->status);
    }

    public function closing(): ApplicationClosing
    {
        return ApplicationClosing::from($this->closing);
    }

    public function opening(): ?\DateTimeImmutable
    {
        return self::day($this->opensOn);
    }

    public function closingDay(): ?\DateTimeImmutable
    {
        return self::day($this->closesOn);
    }

    private static function day(?string $date): ?\DateTimeImmutable
    {
        return null === $date || '' === $date ? null : BusinessTime::at($date);
    }

    public function start(): \DateTimeImmutable
    {
        return BusinessTime::at($this->startDate);
    }

    public function end(): \DateTimeImmutable
    {
        return BusinessTime::at($this->endDate);
    }
}
