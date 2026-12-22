<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CreateCustomer\CreateCustomerHandler;
use App\Commission\Application\CustomerView;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/customers', name: 'api_customers_create', methods: ['POST'], format: 'json')]
final class CreateCustomerController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] CustomerPayload $payload, CreateCustomerHandler $createCustomer): JsonResponse
    {
        return $this->json(CustomerView::of($createCustomer($payload->toCreate())), Response::HTTP_CREATED);
    }
}
