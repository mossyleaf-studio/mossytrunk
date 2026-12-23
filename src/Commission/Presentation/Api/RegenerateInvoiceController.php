<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\RegenerateInvoice\RegenerateInvoiceHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/documents/invoice/regenerate', name: 'api_commissions_invoice_regenerate', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class RegenerateInvoiceController extends AbstractController
{
    public function __invoke(string $id, RegenerateInvoiceHandler $regenerateInvoice, #[MapRequestPayload] ?GenerationPayload $payload = null): Response
    {
        $regenerateInvoice($id, $payload?->day());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
