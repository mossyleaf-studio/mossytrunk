<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DefineDocumentSettings\DefineDocumentSettingsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/document-settings', name: 'api_document_settings_define', methods: ['PUT'], format: 'json')]
final class DefineDocumentSettingsController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] DocumentSettingsPayload $payload, DefineDocumentSettingsHandler $define): Response
    {
        $define($payload->seller(), $payload->firstInvoiceNumber);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
