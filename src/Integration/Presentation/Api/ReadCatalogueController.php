<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ReadCatalogue\ReadCatalogueHandler;
use App\Shared\Application\OwnTransaction;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/catalogue/read', name: 'api_services_catalogue_read', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
#[OwnTransaction('Reads the service catalogue remotely, so the request holds no transaction across its remote call and each write phase is atomic')]
final class ReadCatalogueController extends AbstractController
{
    public function __invoke(string $service, ReadCatalogueHandler $read): JsonResponse
    {
        return $this->json($read($service));
    }
}
