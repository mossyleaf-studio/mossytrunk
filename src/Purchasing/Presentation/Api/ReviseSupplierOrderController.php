<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Purchasing\Application\ReviseSupplierOrder\ReviseSupplierOrderHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Validator\Constraint;

#[Route('/api/supplier-orders/{id}', name: 'api_supplier_orders_update', requirements: ['id' => Requirement::ULID], methods: ['PUT'], format: 'json')]
final class ReviseSupplierOrderController extends AbstractController
{
    public function __invoke(string $id, #[MapRequestPayload(validationGroups: [Constraint::DEFAULT_GROUP, SupplierOrderPayload::REVISION])] SupplierOrderPayload $payload, ReviseSupplierOrderHandler $reviseOrder): Response
    {
        $reviseOrder($id, $payload->toDraft());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
