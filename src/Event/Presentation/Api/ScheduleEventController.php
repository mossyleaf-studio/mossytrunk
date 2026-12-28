<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/events', name: 'api_events_create', methods: ['POST'], format: 'json')]
final class ScheduleEventController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] EventPayload $payload, ScheduleEventHandler $scheduleEvent): JsonResponse
    {
        $id = $scheduleEvent(new ScheduleEvent($payload->name, $payload->location, $payload->start(), $payload->end(), $payload->readyDaysBefore, $payload->status(), $payload->approximate, $payload->opening(), $payload->closing(), $payload->closingDay(), $payload->applicationLink, $payload->priority(), $payload->attendance(), $payload->notes));

        return $this->json(['id' => (string) $id], Response::HTTP_CREATED);
    }
}
