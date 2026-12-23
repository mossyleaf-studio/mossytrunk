<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/variant-archiving', name: 'api_designs_variant_archive', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class ArchiveDesignVariantController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] VariantArchivingPayload $payload, ArchiveDesignVariantHandler $archive): Response
    {
        $archive($id, $payload->label, true === $payload->archived);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
