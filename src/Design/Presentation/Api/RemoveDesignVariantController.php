<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/variant-removal', name: 'api_designs_variant_remove', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class RemoveDesignVariantController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] VariantPayload $payload, RemoveDesignVariantHandler $remove): Response
    {
        $remove($id, $payload->label);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
