<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services', name: 'api_services_add', methods: ['POST'], format: 'json')]
final class AddConnectionController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] AddConnectionPayload $payload, ConnectionPayload $settings, AddConnectionHandler $add): Response
    {
        $add($settings->settings($payload->service, $payload->fields, $payload->salesContext, $payload->unknownItems, true));

        return new Response(status: Response::HTTP_CREATED);
    }
}
