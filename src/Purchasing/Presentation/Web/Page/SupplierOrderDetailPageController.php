<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
#[Route('/supplier-orders/{id}', name: 'supplier_order_show', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class SupplierOrderDetailPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(string $id): Response
    {
        return $this->page->render('SupplierOrderDetailPage', 'supplierOrder', ['orderId' => $id], preload: ["/api/supplier-orders/$id", '/api/suppliers', '/api/products/choices', '/api/categories']);
    }
}
