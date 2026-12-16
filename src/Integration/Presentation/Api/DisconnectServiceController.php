<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\DisconnectService\DisconnectServiceHandler;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/authorization', name: 'api_services_disconnect', requirements: ['service' => RouteRequirement::SERVICE], methods: ['DELETE'], format: 'json')]
final class DisconnectServiceController extends AbstractController
{
    public function __invoke(string $service, DisconnectServiceHandler $disconnect): Response
    {
        $disconnect($service);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
