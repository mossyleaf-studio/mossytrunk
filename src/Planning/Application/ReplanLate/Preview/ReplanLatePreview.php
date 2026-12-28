<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate\Preview;

/**
 * @phpstan-type ReplanItem array{id: string, owner: array{kind: string, id: string, name: string}, from: string, fromEvent: ?string, fromStatus: ?string, fromApproximate: bool, to: ?string, toEvent: ?string, toStatus: ?string, toApproximate: bool, options: list<array{choice: string, event: ?string, status: ?string, approximate: bool, day: string}>}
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
