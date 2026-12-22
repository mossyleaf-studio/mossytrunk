<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\GenerateDocument\GenerateDocumentHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/documents/{kind}/generate', name: 'api_commissions_documents_generate', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class GenerateDocumentController extends AbstractController
{
    public function __invoke(string $id, DocumentKind $kind, GenerateDocumentHandler $generateDocument): Response
    {
        $generateDocument($id, $kind);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
