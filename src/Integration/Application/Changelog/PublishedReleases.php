<?php

declare(strict_types=1);

namespace App\Integration\Application\Changelog;

interface PublishedReleases
{
    /**
     * @return list<Release>|null null when the releases cannot be read
     */
    public function latest(): ?array;
}
