<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DownloadDocument\DownloadDocumentHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/documents/{kind}', name: 'api_commissions_documents_download', requirements: ['id' => Requirement::ULID], methods: ['GET'], format: 'json')]
final class DownloadDocumentController extends AbstractController
{
    public function __invoke(string $id, DocumentKind $kind, DownloadDocumentHandler $downloadDocument, DocumentResponse $response): Response
    {
        return $response->of($downloadDocument($id, $kind), $kind);
    }
}
