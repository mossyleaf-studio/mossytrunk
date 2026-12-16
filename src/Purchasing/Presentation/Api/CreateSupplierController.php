<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\SupplierView;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/suppliers', name: 'api_suppliers_create', methods: ['POST'], format: 'json')]
final class CreateSupplierController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] SupplierPayload $payload, CreateSupplierHandler $createSupplier): JsonResponse
    {
        return $this->json(SupplierView::of($createSupplier($payload->toCreate())), Response::HTTP_CREATED);
    }
}
