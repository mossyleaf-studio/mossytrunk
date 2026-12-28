<?php

declare(strict_types=1);

namespace App\Event\Presentation\Web\Page;

use App\Event\Domain\EventRepository;
use App\Event\Domain\EventTiming;
use App\Shared\Presentation\Web\VuePage;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Ulid;

#[AsController]
#[Route('/events/{id}', name: 'event_show', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class EventDetailPageController
{
    public function __construct(
        private VuePage $page,
        private EventRepository $events,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $id): Response
    {
        $preload = ["/api/events/$id", '/api/categories', "/api/events/$id/stock-checks", '/api/planning-settings'];
        $event = $this->events->findByIds([Ulid::fromString($id)])[$id] ?? null;
        if (false !== $event?->isConfirmed()) {
            array_push($preload, "/api/events/$id/report", "/api/events/$id/target");
        }
        if (EventTiming::Past !== $event?->timingOn($this->clock->now())) {
            $preload[] = "/api/events/$id/preparation";
        }

        return $this->page->render('EventDetailPage', 'event', ['eventId' => $id], preload: $preload);
    }
}
