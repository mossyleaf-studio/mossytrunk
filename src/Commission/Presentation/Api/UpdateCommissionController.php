<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CommissionViews;
use App\Commission\Application\UpdateCommission\UpdateCommissionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}', name: 'api_commissions_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class UpdateCommissionController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] CommissionPayload $payload, UpdateCommissionHandler $updateCommission, CommissionViews $views): JsonResponse
    {
        return $this->json($views->of($updateCommission($payload->toUpdate($id))));
    }
}
