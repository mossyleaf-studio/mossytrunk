<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ConfigureConnection\UpdateConnectionHandler;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}', name: 'api_services_update', requirements: ['service' => RouteRequirement::SERVICE], methods: ['PUT'], format: 'json')]
final class UpdateConnectionController extends AbstractController
{
    public function __invoke(string $service, #[MapRequestPayload] UpdateConnectionPayload $payload, ConnectionPayload $settings, UpdateConnectionHandler $update): Response
    {
        $update($settings->settings($service, $payload->fields, $payload->salesContext, $payload->unknownItems, false));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
