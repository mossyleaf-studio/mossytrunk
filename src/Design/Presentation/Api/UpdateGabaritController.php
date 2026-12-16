<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\GabaritView;
use App\Design\Application\UpdateGabarit\UpdateGabaritHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/gabarits/{id}', name: 'api_gabarits_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class UpdateGabaritController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] GabaritPayload $payload, UpdateGabaritHandler $updateGabarit): JsonResponse
    {
        return $this->json(GabaritView::of($updateGabarit($payload->toUpdate($id))));
    }
}
