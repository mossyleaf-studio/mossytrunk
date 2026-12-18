<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Reporting\Application\ListEvents\ListEventsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/events', name: 'api_events_list', methods: ['GET'], format: 'json')]
final class ListEventsController extends AbstractController
{
    public function __invoke(ListEventsHandler $listEvents): JsonResponse
    {
        return $this->json($listEvents());
    }
}
