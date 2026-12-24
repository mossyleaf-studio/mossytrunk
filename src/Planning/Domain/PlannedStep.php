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
        public ?string $placedFor = null,
        public ?int $placedHalves = null,
    ) {
    }

    /**
     * @param array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool, pinnedStart?: string, pinnedEnd?: string, placedFor?: string, placedHalves?: int} $stored
     */
    public static function fromStored(array $stored): self
    {
        return new self($stored['label'], $stored['days'], $stored['perDesign'] ?? false, $stored['waiting'] ?? false, $stored['done'] ?? false, $stored['pinnedStart'] ?? null, $stored['pinnedEnd'] ?? null, $stored['placedFor'] ?? null, $stored['placedHalves'] ?? null);
    }

    /**
     * @return array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool, pinnedStart?: string, pinnedEnd?: string, placedFor?: string, placedHalves?: int}
     */
    public function stored(): array
    {
        $stored = ['label' => $this->label, 'days' => $this->days, 'perDesign' => $this->perDesign, 'waiting' => $this->waiting, 'done' => $this->done];

        return $stored + array_filter(['pinnedStart' => $this->pinnedStart, 'pinnedEnd' => $this->pinnedEnd, 'placedFor' => $this->placedFor, 'placedHalves' => $this->placedHalves], static fn (string|int|null $value): bool => null !== $value);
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

    public function pinned(string $start, string $end): self
    {
        return $this->done && null === $this->pinnedStart ? $this->held($start, $end) : $this;
    }

    public function held(?string $start, ?string $end): self
    {
        return new self($this->label, $this->days, $this->perDesign, $this->waiting, $this->done, $start, $end);
    }

    public function placed(string $start, string $end, string $lastDay, int $halves): self
    {
        return new self($this->label, $this->days, $this->perDesign, $this->waiting, $this->done, $start, $end, $lastDay, $halves);
    }
}
