<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\ListFormats\ListFormatsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/formats', name: 'api_formats_list', methods: ['GET'], format: 'json')]
final class ListFormatsController extends AbstractController
{
    public function __invoke(ListFormatsHandler $listFormats): JsonResponse
    {
        return $this->json($listFormats());
    }
}
