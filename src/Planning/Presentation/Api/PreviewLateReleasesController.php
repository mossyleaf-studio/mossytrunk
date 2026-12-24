<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\ReplanLate\Preview\PreviewReplanLateHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/late-releases/preview', name: 'api_late_releases_preview', methods: ['POST'], format: 'json')]
final class PreviewLateReleasesController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] LateReleasesPayload $payload, PreviewReplanLateHandler $preview): Response
    {
        return $this->json($preview($payload->choices()));
    }
}
