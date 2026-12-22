<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\Exception\DocumentTooLarge;
use App\Commission\Application\UploadTemplate\UploadTemplateHandler;
use App\Commission\Domain\DocumentKind;
use App\Shared\Presentation\Api\UploadLimit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/document-templates/{kind}', name: 'api_document_templates_upload', methods: ['POST'], format: 'json')]
final class UploadTemplateController extends AbstractController
{
    public function __invoke(DocumentKind $kind, Request $request, UploadTemplateHandler $uploadTemplate): Response
    {
        if (UploadLimit::isExceededBy($request)) {
            throw new DocumentTooLarge(UploadLimit::MAX_BYTES);
        }
        $file = $request->files->get('file');
        $uploadTemplate($kind, $file instanceof UploadedFile && $file->isValid() ? $file->getContent() : '');

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
