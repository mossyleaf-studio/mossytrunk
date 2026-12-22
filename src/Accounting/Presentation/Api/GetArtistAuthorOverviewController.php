<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\GetArtistAuthorOverview\GetArtistAuthorOverviewHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/artist-author', name: 'api_accounting_artist_author', methods: ['GET'], format: 'json')]
final class GetArtistAuthorOverviewController extends AbstractController
{
    public function __invoke(GetArtistAuthorOverviewHandler $overview): JsonResponse
    {
        return $this->json($overview());
    }
}
