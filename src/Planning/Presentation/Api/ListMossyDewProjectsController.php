<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Identity\Application\CurrentUser;
use App\Planning\Application\ListMossyDewProjects\ListMossyDewProjectsHandler;
use App\Shared\Application\OwnTransaction;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/mossydew/projects', name: 'api_mossydew_projects', methods: ['POST'], format: 'json')]
#[OwnTransaction('Reads MossyDew, so the request holds no transaction and no lock across the remote call')]
final class ListMossyDewProjectsController extends AbstractController
{
    public function __invoke(CurrentUser $user, ListMossyDewProjectsHandler $projects): JsonResponse
    {
        return $this->json($projects($user->get()->id()));
    }
}
