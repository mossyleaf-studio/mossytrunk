<?php

declare(strict_types=1);

namespace App\Stock\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
#[Route('/events/{id}/stock-check', name: 'event_stock_check', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class StockCheckPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(string $id): Response
    {
        return $this->page->render('StockCheckPage', 'stockCheck', ['eventId' => $id], preload: ["/api/events/$id/stock-sheet", "/api/events/$id", "/api/events/$id/stock-checks"]);
    }
}
