<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\GetCommission\GetCommissionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}', name: 'api_commissions_get', requirements: ['id' => Requirement::ULID], methods: ['GET'], format: 'json')]
final class GetCommissionController extends AbstractController
{
    public function __invoke(string $id, GetCommissionHandler $getCommission): JsonResponse
    {
        return $this->json($getCommission($id));
    }
}
