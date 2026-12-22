<?php

declare(strict_types=1);

namespace App\Shared\Application\Changelog;

final readonly class Release
{
    public function __construct(public string $tag, public string $publishedAt, public string $body)
    {
    }
}
