<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Identity\Application\CurrentUser;
use App\Planning\Application\ChooseMossyDewProject\ChooseMossyDewProjectHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/mossydew/project', name: 'api_mossydew_project', methods: ['PUT'], format: 'json')]
final class ChooseMossyDewProjectController extends AbstractController
{
    public function __invoke(CurrentUser $user, #[MapRequestPayload] MossyDewProjectPayload $payload, ChooseMossyDewProjectHandler $choose): Response
    {
        $choose($user->get()->id(), $payload->projectId);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
