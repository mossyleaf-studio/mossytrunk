<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/commissions', name: 'commissions', methods: ['GET'])]
final readonly class CommissionsPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('CommissionsPage', 'commissions', preload: ['/api/commissions', '/api/customers']);
    }
}
