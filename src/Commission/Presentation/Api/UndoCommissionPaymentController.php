<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CommissionView;
use App\Commission\Application\UndoCommissionPayment\UndoCommissionPaymentHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/payment', name: 'api_commissions_unpay', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class UndoCommissionPaymentController extends AbstractController
{
    public function __invoke(string $id, UndoCommissionPaymentHandler $undoPayment): JsonResponse
    {
        return $this->json(CommissionView::of($undoPayment($id)));
    }
}
