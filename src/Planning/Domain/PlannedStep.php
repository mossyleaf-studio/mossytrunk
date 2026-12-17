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
    ) {
    }

    /**
     * @param array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool} $stored
     */
    public static function fromStored(array $stored): self
    {
        return new self($stored['label'], $stored['days'], $stored['perDesign'] ?? false, $stored['waiting'] ?? false, $stored['done'] ?? false);
    }

    /**
     * @return array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool}
     */
    public function stored(): array
    {
        return ['label' => $this->label, 'days' => $this->days, 'perDesign' => $this->perDesign, 'waiting' => $this->waiting, 'done' => $this->done];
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
        return new self($this->label, $this->days, $this->perDesign, $this->waiting, $done);
    }
}
