<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\CataloguePublication;
use App\Shared\Application\OwnTransaction;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/catalogue/publish', name: 'api_services_catalogue_publish', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
#[OwnTransaction('Reads and publishes through the service for minutes, so the request holds no transaction across its remote calls and each write phase is atomic')]
final class PublishCatalogueController extends AbstractController
{
    private const int PUBLISH_TIME_LIMIT_SECONDS = 300;

    public function __invoke(string $service, CataloguePublication $publication): JsonResponse
    {
        set_time_limit(self::PUBLISH_TIME_LIMIT_SECONDS);

        return $this->json($publication($service));
    }
}
