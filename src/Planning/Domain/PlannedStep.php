<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final readonly class PlannedStep
{
    public function __construct(
        public string $label,
        public int|float $days,
        public bool $perDesign = false,
        public bool $waiting = false,
        public bool $done = false,
        public ?string $pinnedStart = null,
        public ?string $pinnedEnd = null,
    ) {
    }

    /**
     * @param array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool, pinnedStart?: string, pinnedEnd?: string} $stored
     */
    public static function fromStored(array $stored): self
    {
        return new self($stored['label'], $stored['days'], $stored['perDesign'] ?? false, $stored['waiting'] ?? false, $stored['done'] ?? false, $stored['pinnedStart'] ?? null, $stored['pinnedEnd'] ?? null);
    }

    /**
     * @return array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool, pinnedStart?: string, pinnedEnd?: string}
     */
    public function stored(): array
    {
        $stored = ['label' => $this->label, 'days' => $this->days, 'perDesign' => $this->perDesign, 'waiting' => $this->waiting, 'done' => $this->done];

        return $stored + array_filter(['pinnedStart' => $this->pinnedStart, 'pinnedEnd' => $this->pinnedEnd], static fn (?string $day): bool => null !== $day);
    }

    /**
     * @return array{label: string, days: int|float, perDesign: bool, waiting: bool}
     */
    public function template(): array
    {
        return ['label' => $this->label, 'days' => $this->days, 'perDesign' => $this->perDesign, 'waiting' => $this->waiting];
    }

    public function withDone(bool $done): self
    {
        return new self($this->label, $this->days, $this->perDesign, $this->waiting, $done, $done ? $this->pinnedStart : null, $done ? $this->pinnedEnd : null);
    }

    /**
     * A finished step keeps the days it has.
     */
    public function pinned(string $start, string $end): self
    {
        return $this->done && null === $this->pinnedStart ? $this->held($start, $end) : $this;
    }

    /**
     * Without a start, the end is only the latest day the step may end on.
     */
    public function held(?string $start, ?string $end): self
    {
        return new self($this->label, $this->days, $this->perDesign, $this->waiting, $this->done, $start, $end);
    }
}
