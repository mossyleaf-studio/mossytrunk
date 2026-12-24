<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\Remove\RemoveCommissionWorkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/work', name: 'api_commission_work_remove', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class RemoveCommissionWorkController extends AbstractController
{
    public function __invoke(string $id, RemoveCommissionWorkHandler $remove): Response
    {
        $remove($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
