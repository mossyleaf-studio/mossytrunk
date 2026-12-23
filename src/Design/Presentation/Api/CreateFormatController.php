<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\FormatView;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/formats', name: 'api_formats_create', methods: ['POST'], format: 'json')]
final class CreateFormatController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] FormatPayload $payload, CreateFormatHandler $createFormat): JsonResponse
    {
        return $this->json(FormatView::of($createFormat($payload->toCreate())), Response::HTTP_CREATED);
    }
}
