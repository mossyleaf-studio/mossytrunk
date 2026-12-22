<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

final readonly class Arranged
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(private array $values)
    {
    }

    public function __invoke(string $key): string
    {
        return $this->values[$key];
    }
}
