<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\Save\SaveCommissionWorkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/work', name: 'api_commission_work_save', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class SaveCommissionWorkController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] CommissionWorkPayload $payload, SaveCommissionWorkHandler $save): Response
    {
        $save($payload->toInput($id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
