<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\RestoreCategory\RestoreCategoryHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/categories/{id}/archive', name: 'api_categories_restore', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class RestoreCategoryController extends AbstractController
{
    public function __invoke(string $id, RestoreCategoryHandler $restoreCategory): Response
    {
        $restoreCategory($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
