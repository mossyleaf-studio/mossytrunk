<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\TickAdaptation\TickAdaptationHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/renditions/{renditionId}/adaptations', name: 'api_designs_rendition_tick', requirements: ['id' => Requirement::ULID, 'renditionId' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class TickAdaptationController extends AbstractController
{
    public function __invoke(string $id, string $renditionId, #[MapRequestPayload] TickAdaptationPayload $payload, TickAdaptationHandler $tick): Response
    {
        $tick($id, $renditionId, $payload->adaptation, true === $payload->done);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
