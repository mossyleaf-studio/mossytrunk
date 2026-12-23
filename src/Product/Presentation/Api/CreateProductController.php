<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/products', name: 'api_products_create', methods: ['POST'], format: 'json')]
final class CreateProductController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ProductPayload $payload, CreateProductHandler $createProduct): JsonResponse
    {
        $id = $createProduct(new CreateProduct(
            $payload->name,
            $payload->sellingPrice,
            $payload->variants,
            $payload->categoryId,
            $payload->lowStockThreshold,
            $payload->reference,
            $payload->pricesByChannel(),
            $payload->kind(),
            $payload->formatPrices(),
        ));

        return $this->json(['id' => (string) $id], Response::HTTP_CREATED);
    }
}
