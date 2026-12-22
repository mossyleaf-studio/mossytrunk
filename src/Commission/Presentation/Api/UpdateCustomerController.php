<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CustomerView;
use App\Commission\Application\UpdateCustomer\UpdateCustomerHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/customers/{id}', name: 'api_customers_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class UpdateCustomerController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] CustomerPayload $payload, UpdateCustomerHandler $updateCustomer): JsonResponse
    {
        return $this->json(CustomerView::of($updateCustomer($payload->toUpdate($id))));
    }
}
