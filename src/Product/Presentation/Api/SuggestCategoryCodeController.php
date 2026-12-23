<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\SuggestCategoryCode\SuggestCategoryCodeHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/categories/code-suggestion', name: 'api_categories_code_suggestion', methods: ['GET'], format: 'json')]
final class SuggestCategoryCodeController extends AbstractController
{
    public function __invoke(SuggestCategoryCodeHandler $suggest, #[MapQueryParameter] string $name = ''): JsonResponse
    {
        return $this->json(['code' => $suggest($name)]);
    }
}
