<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CommissionView;
use App\Commission\Application\MarkCommissionPaid\MarkCommissionPaidHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/payment', name: 'api_commissions_pay', requirements: ['id' => Requirement::ULID], methods: ['POST'], format: 'json')]
final class MarkCommissionPaidController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload] PaymentPayload $payload, MarkCommissionPaidHandler $markPaid): JsonResponse
    {
        return $this->json(CommissionView::of($markPaid($id, $payload->day())));
    }
}
