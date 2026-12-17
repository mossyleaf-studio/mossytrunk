<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Design\Application\DesignProduct\DesignProductHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/products/{id}/design', name: 'api_products_design', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class DesignProductController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] DesignProductPayload $payload, DesignProductHandler $designProduct): JsonResponse
    {
        return $this->json(['designId' => (string) $designProduct($id, $payload->gabaritId, $payload->collectionId)], Response::HTTP_CREATED);
    }
}
