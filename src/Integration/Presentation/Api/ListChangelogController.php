<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ListChangelog\ListChangelogHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/changelog', name: 'api_changelog', methods: ['GET'], format: 'json')]
final class ListChangelogController extends AbstractController
{
    public function __invoke(ListChangelogHandler $changelog): JsonResponse
    {
        return $this->json($changelog());
    }
}
