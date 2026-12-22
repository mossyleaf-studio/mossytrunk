<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\PreviewTemplate\PreviewTemplateHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/document-templates/{kind}/preview', name: 'api_document_templates_preview', methods: ['GET'], format: 'json')]
final class PreviewTemplateController extends AbstractController
{
    public function __invoke(DocumentKind $kind, PreviewTemplateHandler $previewTemplate): JsonResponse
    {
        return $this->json($previewTemplate($kind));
    }
}
