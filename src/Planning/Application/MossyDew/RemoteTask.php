<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\TaskContent;

final readonly class RemoteTask
{
    public function __construct(
        public string $id,
        public ?string $notes,
        public TaskContent $content,
        public ?string $externalId = null,
    ) {
    }
}
