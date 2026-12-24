<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\Tick\TickCommissionWorkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/work/done', name: 'api_commission_work_tick', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class TickCommissionWorkController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] TickCommissionWorkPayload $payload, TickCommissionWorkHandler $tick): Response
    {
        $tick($id, $payload->done);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
