<?php

declare(strict_types=1);

namespace App\Presentation\Api\Integration;

use App\Application\Integration\CataloguePublication;
use App\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/catalogue/publish', name: 'api_services_catalogue_publish', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
final class PublishCatalogueController extends AbstractController
{
    public function __invoke(string $service, CataloguePublication $publication): JsonResponse
    {
        return $this->json($publication($service));
    }
}
