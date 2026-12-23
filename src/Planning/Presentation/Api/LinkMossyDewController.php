<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Identity\Application\CurrentUser;
use App\Planning\Application\LinkMossyDew\LinkMossyDewHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/mossydew/token', name: 'api_mossydew_link', methods: ['PUT'], format: 'json')]
final class LinkMossyDewController extends AbstractController
{
    public function __invoke(CurrentUser $user, #[MapRequestPayload] MossyDewTokenPayload $payload, LinkMossyDewHandler $link): Response
    {
        $link($user->get()->id(), $payload->token);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
