<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\Variants\RenameCategoryVariantHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/categories/{id}/variant-renaming', name: 'api_categories_rename_variant', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class RenameCategoryVariantController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] RenameCategoryVariantPayload $payload, RenameCategoryVariantHandler $renameVariant): Response
    {
        $renameVariant($id, $payload->from, $payload->to);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
