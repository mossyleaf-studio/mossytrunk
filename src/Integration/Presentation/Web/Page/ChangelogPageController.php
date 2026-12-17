<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/settings/changelog', name: 'changelog', methods: ['GET'])]
final readonly class ChangelogPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('ChangelogPage', 'changelog', preload: ['/api/changelog']);
    }
}
