<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DeleteCommission\DeleteCommissionHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}', name: 'api_commissions_delete', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class DeleteCommissionController extends AbstractController
{
    public function __invoke(string $id, DeleteCommissionHandler $deleteCommission): Response
    {
        $deleteCommission($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
