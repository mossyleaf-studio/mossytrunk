<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\ListCategories\ListCategoriesHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/categories', name: 'api_categories_list', methods: ['GET'], format: 'json')]
final class ListCategoriesController extends AbstractController
{
    public function __invoke(ListCategoriesHandler $listCategories): JsonResponse
    {
        return $this->json($listCategories());
    }
}
