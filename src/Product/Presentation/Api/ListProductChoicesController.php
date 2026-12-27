<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\ListProductChoices\ListProductChoicesHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/products/choices', name: 'api_products_choices', methods: ['GET'], format: 'json')]
final class ListProductChoicesController extends AbstractController
{
    public function __invoke(ListProductChoicesHandler $listProductChoices): JsonResponse
    {
        return new JsonResponse($listProductChoices());
    }
}
