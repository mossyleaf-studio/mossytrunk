<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\ExportOrders\ExportOrdersHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/orders.csv', name: 'api_accounting_orders_csv', methods: ['GET'], format: 'csv')]
final class ExportOrdersController extends AbstractController
{
    public function __invoke(ExportOrdersHandler $export, #[MapQueryString(validationFailedStatusCode: 422)] ExportOrdersQuery $query): Response
    {
        $csv = $export($query->from, $query->to);

        return new Response($csv->content, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $csv->filename),
            'X-Order-Count' => (string) $csv->orderCount,
        ]);
    }
}
