<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\AdjustRendition\AdjustRenditionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/renditions/{renditionId}', name: 'api_designs_rendition_adjust', requirements: ['id' => Requirement::ULID, 'renditionId' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class AdjustRenditionController extends AbstractController
{
    public function __invoke(string $id, string $renditionId, #[MapRequestPayload] RenditionPayload $payload, AdjustRenditionHandler $adjust): Response
    {
        $adjust($payload->toCommand($id, $renditionId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
