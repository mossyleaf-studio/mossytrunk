<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route('/channels', name: 'channels', methods: ['GET'])]
final readonly class ChannelsPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(): Response
    {
        return $this->page->render('ChannelsPage', 'channels', preload: ['/api/sales-channels', '/api/services']);
    }
}
