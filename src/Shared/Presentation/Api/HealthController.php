<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use App\Shared\Application\DatabaseProbe;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/health', name: 'health', methods: ['GET'], defaults: ['transactional' => false])]
final readonly class HealthController
{
    public function __construct(private DatabaseProbe $probe)
    {
    }

    public function __invoke(): Response
    {
        return new Response(status: $this->probe->answers() ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
