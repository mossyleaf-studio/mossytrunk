<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Web\Page;

use App\Shared\Presentation\Web\VuePage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
#[Route('/channels/{id}', name: 'channel_show', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
final readonly class ChannelDetailPageController
{
    public function __construct(private VuePage $page)
    {
    }

    public function __invoke(string $id): Response
    {
        return $this->page->render('ChannelDetailPage', 'channel', ['channelId' => $id], preload: ["/api/sales-channels/$id", '/api/sales-channels', '/api/products/choices', '/api/services']);
    }
}
