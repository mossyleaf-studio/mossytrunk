<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\DeleteCategory\DeleteCategoryHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/categories/{id}', name: 'api_categories_delete', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class DeleteCategoryController extends AbstractController
{
    public function __invoke(string $id, DeleteCategoryHandler $deleteCategory): Response
    {
        $deleteCategory($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
