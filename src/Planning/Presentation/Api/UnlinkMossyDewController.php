<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Identity\Application\CurrentUser;
use App\Planning\Application\UnlinkMossyDew\UnlinkMossyDewHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/mossydew', name: 'api_mossydew_unlink', methods: ['DELETE'], format: 'json')]
final class UnlinkMossyDewController extends AbstractController
{
    public function __invoke(CurrentUser $user, UnlinkMossyDewHandler $unlink): Response
    {
        $unlink($user->get()->id());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
