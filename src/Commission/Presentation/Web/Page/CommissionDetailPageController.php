<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
#[Route('/commissions/{id}', name: 'commission_show', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class CommissionDetailPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(string $id): Response
    {
        return $this->page->render('CommissionDetailPage', 'commission', ['commissionId' => $id], preload: ["/api/commissions/$id", "/api/commissions/$id/work", '/api/customers']);
    }
}
