<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\ReplanLate\Apply\ReplanLateHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/late-releases', name: 'api_late_releases_replan', methods: ['POST'], format: 'json')]
final class ReplanLateReleasesController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] LateReleasesPayload $payload, ReplanLateHandler $replan): Response
    {
        $replan($payload->choices());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
