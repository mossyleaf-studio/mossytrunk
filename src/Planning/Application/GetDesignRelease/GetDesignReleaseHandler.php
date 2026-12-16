<?php

declare(strict_types=1);

namespace App\Planning\Application\GetDesignRelease;

use App\Design\Domain\DesignRepository;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\ReleaseViews;
use App\Planning\Domain\ReleaseRepository;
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
