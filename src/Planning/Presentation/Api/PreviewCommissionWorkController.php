<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\Preview\PreviewCommissionWorkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/work/preview', name: 'api_commission_work_preview', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class PreviewCommissionWorkController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] CommissionWorkPayload $payload, PreviewCommissionWorkHandler $preview): Response
    {
        return $this->json($preview($payload->toInput($id)));
    }
}
