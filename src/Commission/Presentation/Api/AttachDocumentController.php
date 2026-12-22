<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\AttachDocument\AttachDocumentHandler;
use App\Commission\Application\Exception\DocumentTooLarge;
use App\Commission\Domain\DocumentKind;
use App\Shared\Presentation\Api\UploadLimit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/documents/{kind}', name: 'api_commissions_documents_attach', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class AttachDocumentController extends AbstractController
{
    public function __invoke(string $id, DocumentKind $kind, Request $request, AttachDocumentHandler $attachDocument): Response
    {
        if (UploadLimit::isExceededBy($request)) {
            throw new DocumentTooLarge(UploadLimit::MAX_BYTES);
        }
        $file = $request->files->get('file');
        $attachDocument($id, $kind, $file instanceof UploadedFile && $file->isValid() ? $file->getContent() : '');

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
