<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Identity\Application\CurrentUser;
use App\Planning\Application\GetMossyDewLink\GetMossyDewLinkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/mossydew', name: 'api_mossydew_show', methods: ['GET'], format: 'json')]
final class ShowMossyDewController extends AbstractController
{
    public function __invoke(CurrentUser $user, GetMossyDewLinkHandler $get): JsonResponse
    {
        return $this->json($get($user->get()->id()));
    }
}
