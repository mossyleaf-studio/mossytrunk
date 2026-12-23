<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

final readonly class RemoteChanges
{
    /**
     * @param array<string, RemoteTask> $changed
     * @param list<string>              $deleted
     */
    public function __construct(
        public array $changed,
        public array $deleted,
        public string $cursor,
    ) {
    }
}
