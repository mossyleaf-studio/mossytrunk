<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\RemoveDocument\RemoveDocumentHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/documents/{kind}', name: 'api_commissions_documents_remove', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class RemoveDocumentController extends AbstractController
{
    public function __invoke(string $id, DocumentKind $kind, RemoveDocumentHandler $removeDocument): Response
    {
        $removeDocument($id, $kind);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
