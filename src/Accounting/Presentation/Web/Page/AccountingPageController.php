<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/accounting', name: 'accounting', methods: ['GET'])]
final readonly class AccountingPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('AccountingPage', 'accounting', preload: ['/api/accounting/urssaf', '/api/accounting/stock-potential', '/api/accounting/artist-author']);
    }
}
