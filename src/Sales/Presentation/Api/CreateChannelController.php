<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Api;

use App\Sales\Application\CreateChannel\CreateChannelHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/sales-channels', name: 'api_sales_channels_create', methods: ['POST'], format: 'json')]
final class CreateChannelController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ChannelPayload $payload, CreateChannelHandler $createChannel): JsonResponse
    {
        return $this->json(['id' => (string) $createChannel($payload->name, $payload->kind(), $payload->service)], Response::HTTP_CREATED);
    }
}
