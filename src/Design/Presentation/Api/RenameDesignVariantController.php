<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/variant-renaming', name: 'api_designs_variant_rename', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class RenameDesignVariantController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] VariantRenamingPayload $payload, RenameDesignVariantHandler $handle): Response
    {
        $handle($id, $payload->from, $payload->to);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
