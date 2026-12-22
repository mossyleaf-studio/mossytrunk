<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\ListCommissions\ListCommissionsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/commissions', name: 'api_commissions_list', methods: ['GET'], format: 'json')]
final class ListCommissionsController extends AbstractController
{
    public function __invoke(ListCommissionsHandler $listCommissions): JsonResponse
    {
        return $this->json($listCommissions());
    }
}
