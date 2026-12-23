<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\ArchiveCategory\ArchiveCategoryHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/categories/{id}/archive', name: 'api_categories_archive', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class ArchiveCategoryController extends AbstractController
{
    public function __invoke(string $id, ArchiveCategoryHandler $archiveCategory): Response
    {
        $archiveCategory($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
