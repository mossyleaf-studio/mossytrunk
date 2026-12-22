<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CommissionViews;
use App\Commission\Application\CreateCommission\CreateCommissionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/commissions', name: 'api_commissions_create', methods: ['POST'], format: 'json')]
final class CreateCommissionController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] CommissionPayload $payload, CreateCommissionHandler $createCommission, CommissionViews $views): JsonResponse
    {
        return $this->json($views->of($createCommission($payload->toCreate())), Response::HTTP_CREATED);
    }
}
