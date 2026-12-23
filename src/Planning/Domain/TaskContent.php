<?php

declare(strict_types=1);

namespace App\Planning\Domain;

final readonly class TaskContent
{
    public function __construct(
        public string $title,
        public ?string $plannedOn,
        public ?string $dueOn,
        public ?string $projectId,
        public bool $done,
    ) {
    }

    public function completed(): self
    {
        return new self($this->title, $this->plannedOn, $this->dueOn, $this->projectId, true);
    }

    public function in(?string $projectId): self
    {
        return new self($this->title, $this->plannedOn, $this->dueOn, $projectId, $this->done);
    }
}
