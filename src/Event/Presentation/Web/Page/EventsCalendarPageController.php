<?php

declare(strict_types=1);

namespace App\Event\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/events/calendar', name: 'events_calendar', methods: ['GET'])]
final readonly class EventsCalendarPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('EventCalendarPage', 'events_calendar', preload: ['/api/events/calendar', '/api/planning-settings']);
    }
}
