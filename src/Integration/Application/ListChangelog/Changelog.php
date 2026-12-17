<?php

declare(strict_types=1);

namespace App\Integration\Application\ListChangelog;

final readonly class Changelog
{
    /**
     * @param list<ReleaseView> $releases
     */
    public function __construct(public bool $available, public array $releases)
    {
    }
}
