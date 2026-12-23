<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\FormatView;
use App\Design\Application\UpdateFormat\UpdateFormatHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/formats/{id}', name: 'api_formats_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class UpdateFormatController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] FormatPayload $payload, UpdateFormatHandler $updateFormat): JsonResponse
    {
        return $this->json(FormatView::of($updateFormat($payload->toUpdate($id))));
    }
}
