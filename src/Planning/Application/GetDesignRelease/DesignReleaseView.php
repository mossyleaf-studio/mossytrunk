<?php

declare(strict_types=1);

namespace App\Planning\Application\GetDesignRelease;

use App\Planning\Application\ReleaseView;

final readonly class DesignReleaseView
{
    public function __construct(
        public ?ReleaseView $release,
        public bool $inherited,
    ) {
    }
}
