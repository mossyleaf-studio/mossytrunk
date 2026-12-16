<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\PublishReferences\PublishReferencesHandler;
use App\Shared\Application\OwnTransaction;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/references', name: 'api_services_references', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
#[OwnTransaction('Writes references to the service one listing at a time, so the request holds no transaction across its remote calls and a refreshed token is kept when one fails')]
final class PublishReferencesController extends AbstractController
{
    public function __invoke(string $service, PublishReferencesHandler $publish): JsonResponse
    {
        return $this->json($publish($service));
    }
}
