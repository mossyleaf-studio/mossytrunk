<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogue;
use App\Order\Application\MarkOrderLineOutsideCatalogue\MarkOrderLineOutsideCatalogueHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/orders/{id}/lines/{lineId}/outside-catalogue', name: 'api_orders_mark_line_outside_catalogue', requirements: ['id' => Requirement::ULID, 'lineId' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class MarkOrderLineOutsideCatalogueController extends AbstractController
{
    public function __invoke(string $id, string $lineId, MarkOrderLineOutsideCatalogueHandler $mark): Response
    {
        $mark(new MarkOrderLineOutsideCatalogue($id, $lineId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
