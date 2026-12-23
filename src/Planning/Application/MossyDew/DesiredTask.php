<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\TaskContent;
use Symfony\Component\Uid\Ulid;

final readonly class DesiredTask
{
    public function __construct(
        public Ulid $releaseId,
        public string $step,
        public TaskContent $content,
        public bool $past,
    ) {
    }

    public function key(): string
    {
        return SyncedTask::keyOf($this->releaseId, $this->step);
    }

    public function externalId(): string
    {
        return 'mossytrunk:'.$this->releaseId.':'.substr(hash('sha256', $this->step), 0, 32);
    }
}
