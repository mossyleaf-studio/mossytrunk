<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\CategoryView;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/categories', name: 'api_categories_create', methods: ['POST'], format: 'json')]
final class CreateCategoryController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] CategoryPayload $payload, CreateCategoryHandler $createCategory): JsonResponse
    {
        return $this->json(CategoryView::fromCategory($createCategory($payload->name, $payload->color, $payload->code, $payload->variants ?? [], $payload->prefixesNames ?? true, $payload->usualPrices ?? [])), Response::HTTP_CREATED);
    }
}
