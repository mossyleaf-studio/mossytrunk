<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\AddDesignVariant\AddDesignVariantHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/variants', name: 'api_designs_variant_add', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class AddDesignVariantController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] VariantPayload $payload, AddDesignVariantHandler $handle): Response
    {
        $handle($id, $payload->label);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
