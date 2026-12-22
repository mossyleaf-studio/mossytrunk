<?php

declare(strict_types=1);

namespace App\Shared\Application\ListChangelog;

use App\Shared\Application\Changelog\NoteSection;

final readonly class ReleaseView
{
    /**
     * @param list<NoteSection> $sections
     */
    public function __construct(public string $tag, public string $publishedAt, public array $sections)
    {
    }
}
