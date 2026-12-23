<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\SuggestProductReference\SuggestProductReferenceHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Ulid;

#[Route('/api/products/reference-suggestion', name: 'api_products_reference_suggestion', methods: ['GET'], format: 'json')]
final class SuggestProductReferenceController extends AbstractController
{
    public function __invoke(SuggestProductReferenceHandler $suggest, #[MapQueryParameter] string $name = '', #[MapQueryParameter] string $categoryId = ''): JsonResponse
    {
        return $this->json(['reference' => $suggest(Ulid::isValid($categoryId) ? Ulid::fromString($categoryId) : null, $name)]);
    }
}
