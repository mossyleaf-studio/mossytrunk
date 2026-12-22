<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\GetDocumentSettings\GetDocumentSettingsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/document-settings', name: 'api_document_settings_get', methods: ['GET'], format: 'json')]
final class GetDocumentSettingsController extends AbstractController
{
    public function __invoke(GetDocumentSettingsHandler $getSettings): JsonResponse
    {
        return $this->json($getSettings());
    }
}
