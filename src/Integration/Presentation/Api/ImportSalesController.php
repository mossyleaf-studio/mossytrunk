<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Shared\Application\OwnTransaction;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/import', name: 'api_services_import', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
#[OwnTransaction('Reads the service for minutes, so the request holds no transaction across its remote calls and each write phase is atomic')]
final class ImportSalesController extends AbstractController
{
    private const int IMPORT_TIME_LIMIT_SECONDS = 300;

    public function __invoke(string $service, ImportSalesHandler $import): JsonResponse
    {
        set_time_limit(self::IMPORT_TIME_LIMIT_SECONDS);

        return $this->json($import($service));
    }
}
