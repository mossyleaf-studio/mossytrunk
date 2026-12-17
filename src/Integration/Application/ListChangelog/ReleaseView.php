<?php

declare(strict_types=1);

namespace App\Integration\Application\ListChangelog;

use App\Integration\Application\Changelog\NoteSection;

final readonly class ReleaseView
{
    /**
     * @param list<NoteSection> $sections
     */
    public function __construct(public string $tag, public string $publishedAt, public array $sections)
    {
    }
}
