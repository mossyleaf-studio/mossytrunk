<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\ListCustomers\ListCustomersHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/customers', name: 'api_customers_list', methods: ['GET'], format: 'json')]
final class ListCustomersController extends AbstractController
{
    public function __invoke(ListCustomersHandler $listCustomers): JsonResponse
    {
        return $this->json($listCustomers());
    }
}
