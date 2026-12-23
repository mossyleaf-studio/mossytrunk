<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\WithdrawRendition\WithdrawRenditionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/designs/{id}/renditions/{renditionId}', name: 'api_designs_rendition_withdraw', requirements: ['id' => Requirement::ULID, 'renditionId' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class WithdrawRenditionController extends AbstractController
{
    public function __invoke(string $id, string $renditionId, WithdrawRenditionHandler $withdraw): Response
    {
        $withdraw($id, $renditionId);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
