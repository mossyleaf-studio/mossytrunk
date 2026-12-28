<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Event\Application\ListCalendarEvents\ListCalendarEventsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/events/calendar', name: 'api_events_calendar', methods: ['GET'], format: 'json')]
final class ListCalendarEventsController extends AbstractController
{
    public function __invoke(ListCalendarEventsHandler $listCalendarEvents): JsonResponse
    {
        return $this->json($listCalendarEvents());
    }
}
