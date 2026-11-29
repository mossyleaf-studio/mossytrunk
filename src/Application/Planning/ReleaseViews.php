<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Design\DesignRepository;
use App\Domain\Planning\Release;

final readonly class ReleaseViews
{
    public function __construct(
        private DesignRepository $designs,
    ) {
    }

    public function of(Release $release, PlanningDay $day): ReleaseView
    {
        $collection = $release->collection();

        return ReleaseView::of($release, $day, null === $collection ? 1 : $this->designs->countInCollection($collection));
    }
}
