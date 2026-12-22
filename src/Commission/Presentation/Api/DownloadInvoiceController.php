<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DownloadInvoice\DownloadInvoiceHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/invoices/{number}', name: 'api_commissions_invoices_download', requirements: ['id' => Requirement::ULID, 'number' => '[1-9][0-9]{0,8}'], methods: ['GET'], format: 'json')]
final class DownloadInvoiceController extends AbstractController
{
    public function __invoke(string $id, int $number, DownloadInvoiceHandler $downloadInvoice, DocumentResponse $response): Response
    {
        return $response->of($downloadInvoice($id, $number), DocumentKind::Invoice, $number);
    }
}
