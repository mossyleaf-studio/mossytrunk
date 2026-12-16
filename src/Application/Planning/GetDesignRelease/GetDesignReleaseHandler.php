<?php

declare(strict_types=1);

namespace App\Application\Planning\GetDesignRelease;

use App\Application\Planning\PlanningCalendar;
use App\Application\Planning\ReleaseViews;
use App\Domain\Design\DesignRepository;
use App\Domain\Planning\ReleaseRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetDesignReleaseHandler
{
    public function __construct(
        private DesignRepository $designs,
        private ReleaseRepository $releases,
        private PlanningCalendar $calendar,
        private ReleaseViews $views,
    ) {
    }

    public function __invoke(string $designId): DesignReleaseView
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $own = $this->releases->ofDesign($design->id());
        $collection = $design->collection();
        $release = $own ?? (null === $collection ? null : $this->releases->ofCollection($collection->id()));

        return new DesignReleaseView(
            null === $release ? null : $this->views->of([$release], $this->calendar->today())[0],
            null === $own && null !== $release,
        );
    }
}
