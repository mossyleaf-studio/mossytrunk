<?php

declare(strict_types=1);

namespace App\Integration\Application\PublishCatalogue;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Integration\Application\CataloguePublishing;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Connectors;
use App\Integration\Application\Exception\EmptyCatalogue;
use App\Integration\Application\StockedCatalogue;
use App\Integration\Application\UpcomingEvent;
use App\Sales\Domain\SalesChannelRepository;
use Psr\Clock\ClockInterface;

final readonly class PublishCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionOpening $opening,
        private SalesChannelRepository $channels,
        private StockedCatalogue $catalogue,
        private EventRepository $events,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<string> $leftOut
     */
    public function __invoke(string $service, array $leftOut): PublishedCatalogue
    {
        $connector = $this->connectors->capable($service, CataloguePublishing::class);
        $label = $connector->describe()->label;
        $credentials = $this->opening->of($connector)->credentials;

        $products = $this->catalogue->pricedOn($this->channels->linkedTo($service)?->id());
        if ([] === $products) {
            throw new EmptyCatalogue($label);
        }
        $events = array_map(self::upcoming(...), $this->events->notOverOn($this->clock->now()));
        $changes = $connector->publishCatalogue($credentials, $products, $events, $leftOut);

        return new PublishedCatalogue($label, \count($products), $changes->created, $changes->updated, $changes->retired);
    }

    private static function upcoming(Event $event): UpcomingEvent
    {
        return new UpcomingEvent((string) $event->id(), $event->name(), $event->location(), $event->period()->start()->format('Y-m-d'), $event->period()->end()->format('Y-m-d'));
    }
}
