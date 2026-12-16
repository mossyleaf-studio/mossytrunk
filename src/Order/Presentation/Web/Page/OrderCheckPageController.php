<?php

declare(strict_types=1);

namespace App\Order\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
#[Route('/events/{id}/check', name: 'event_order_check', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class OrderCheckPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(string $id): Response
    {
        return $this->page->render('OrderCheckPage', 'orderCheck', ['eventId' => $id], preload: ["/api/events/$id/orders-to-check", "/api/events/$id"]);
    }
}
