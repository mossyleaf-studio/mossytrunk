<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\CataloguePublication;
use App\Shared\Presentation\RouteRequirement;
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
