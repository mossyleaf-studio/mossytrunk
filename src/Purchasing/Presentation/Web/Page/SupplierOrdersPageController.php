<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/supplier-orders', name: 'supplier_orders', methods: ['GET'])]
final readonly class SupplierOrdersPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('SupplierOrdersPage', 'supplierOrders', preload: ['/api/supplier-orders', '/api/suppliers', '/api/products/choices', '/api/categories']);
    }
}
