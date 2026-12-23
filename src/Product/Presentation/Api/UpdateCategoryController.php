<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\PriceCategory\PriceCategoryHandler;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/categories/{id}', name: 'api_categories_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class UpdateCategoryController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] UpdateCategoryPayload $payload, UpdateCategoryHandler $updateCategory, PriceCategoryHandler $priceCategory): Response
    {
        $updateCategory($id, $payload->name, $payload->color, $payload->code, $payload->variants, $payload->prefixesNames, $payload->archivedVariants);
        if (null !== $payload->usualPrices) {
            $priceCategory($id, $payload->usualPrices);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
