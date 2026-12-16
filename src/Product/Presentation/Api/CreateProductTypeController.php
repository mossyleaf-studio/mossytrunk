<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProductTypes\ProductTypeView;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/product-types', name: 'api_product_types_create', methods: ['POST'], format: 'json')]
final class CreateProductTypeController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ProductTypePayload $payload, CreateProductTypeHandler $createType): JsonResponse
    {
        return $this->json(ProductTypeView::fromType($createType($payload->name, $payload->color, $payload->code, $payload->variants ?? [], $payload->prefixesNames ?? true)), Response::HTTP_CREATED);
    }
}
