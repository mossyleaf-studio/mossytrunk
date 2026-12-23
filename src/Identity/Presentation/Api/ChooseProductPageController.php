<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Api;

use App\Identity\Application\ChooseProductPage\ChooseProductPageHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/me/product-page', name: 'api_me_product_page', methods: ['PUT'], format: 'json')]
final class ChooseProductPageController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ProductPagePayload $payload, ChooseProductPageHandler $chooseProductPage): Response
    {
        $chooseProductPage($payload->newProductPage);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
