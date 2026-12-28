<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Event\Application\ListUnconfirmedEvents\ListUnconfirmedEventsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/events/unconfirmed', name: 'api_events_unconfirmed', methods: ['GET'], format: 'json')]
final class ListUnconfirmedEventsController extends AbstractController
{
    public function __invoke(ListUnconfirmedEventsHandler $listUnconfirmedEvents): JsonResponse
    {
        return $this->json($listUnconfirmedEvents());
    }
}
