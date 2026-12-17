<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Design\Application\AttachProductToDesign\AttachProductToDesignHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/products/{id}/attach-design', name: 'api_products_attach_design', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class AttachProductToDesignController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] AttachProductToDesignPayload $payload, AttachProductToDesignHandler $attach): JsonResponse
    {
        return $this->json(['designId' => (string) $attach($id, $payload->designId, $payload->gabaritId)], Response::HTTP_CREATED);
    }
}
