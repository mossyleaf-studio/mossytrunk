<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Event\Domain\EventRepository;
use App\Planning\Domain\Release;
use Symfony\Component\Uid\Ulid;

final readonly class ReleaseViews
{
    public function __construct(
        private DesignRepository $designs,
        private DesignCollectionRepository $collections,
        private EventRepository $events,
    ) {
    }

    /**
     * @param list<Release> $releases
     *
     * @return list<ReleaseView>
     */
    public function of(array $releases, PlanningDay $day): array
    {
        $events = $this->events->findByIds(Related::ids(array_map(static fn (Release $release): ?Ulid => $release->eventId(), $releases)));
        $collections = $this->collections->findByIds(Related::ids(array_map(static fn (Release $release): ?Ulid => $release->collectionId(), $releases)));
        $designs = $this->designs->findByIds(Related::ids(array_map(static fn (Release $release): ?Ulid => $release->designId(), $releases)));
        $designCounts = $this->designs->countInCollections(Related::ids(array_map(static fn (Release $release): ?Ulid => $release->collectionId(), $releases)));

        return array_map(function (Release $release) use ($day, $events, $collections, $designs, $designCounts): ReleaseView {
            $collection = Related::maybe($collections, $release->collectionId(), 'collection');
            $design = Related::maybe($designs, $release->designId(), 'design');
            $owner = null !== $collection
                ? ['kind' => 'collection', 'id' => (string) $collection->id(), 'name' => $collection->name()]
                : ['kind' => 'design', 'id' => (string) ($design ?? throw new \LogicException())->id(), 'name' => $design->name()];

            return ReleaseView::of(
                $release,
                $day,
                null === $collection ? 1 : $designCounts[(string) $collection->id()] ?? 0,
                $owner,
                Related::maybe($events, $release->eventId(), 'event'),
            );
        }, $releases);
    }
}
