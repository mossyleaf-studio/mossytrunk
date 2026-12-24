<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate\Preview;

/**
 * @phpstan-type ReplanItem array{id: string, owner: array{kind: string, id: string, name: string}, from: string, fromEvent: ?string, to: ?string, toEvent: ?string, options: list<array{choice: string, event: ?string, day: string}>}
 */
final readonly class ReplanLatePreview
{
    /**
     * @param list<ReplanItem> $releases
     */
    public function __construct(public array $releases)
    {
    }
}
