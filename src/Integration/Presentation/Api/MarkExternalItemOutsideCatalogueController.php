<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\MarkExternalItemOutsideCatalogue\MarkExternalItemOutsideCatalogueHandler;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/services/{service}/items/{id}/outside-catalogue', name: 'api_services_items_outside_catalogue', requirements: ['service' => RouteRequirement::SERVICE, 'id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class MarkExternalItemOutsideCatalogueController extends AbstractController
{
    public function __invoke(string $service, string $id, MarkExternalItemOutsideCatalogueHandler $mark): Response
    {
        $mark($service, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
