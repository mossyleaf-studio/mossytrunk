<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\DeleteFormat\DeleteFormatHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/formats/{id}', name: 'api_formats_delete', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class DeleteFormatController extends AbstractController
{
    public function __invoke(string $id, DeleteFormatHandler $deleteFormat): Response
    {
        $deleteFormat($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
