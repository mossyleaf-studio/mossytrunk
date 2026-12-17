<?php

declare(strict_types=1);

namespace App\Integration\Application\Changelog;

final readonly class NoteSection
{
    /**
     * @param list<NoteItem> $items
     */
    public function __construct(public string $title, public array $items)
    {
    }
}
