<?php

declare(strict_types=1);

namespace App\Product\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/products', name: 'products', methods: ['GET'])]
final readonly class ProductsPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('ProductsPage', 'products', preload: ['/api/products', '/api/product-types', '/api/services', '/api/sales-channels']);
    }
}
