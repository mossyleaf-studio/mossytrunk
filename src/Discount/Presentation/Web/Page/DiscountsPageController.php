<?php

declare(strict_types=1);

namespace App\Discount\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/discounts', name: 'discounts', methods: ['GET'])]
final readonly class DiscountsPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('DiscountsPage', 'discounts', preload: ['/api/discount-rules', '/api/products/choices', '/api/categories']);
    }
}
