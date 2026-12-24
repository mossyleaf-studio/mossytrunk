<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\Show\ShowCommissionWorkHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/commissions/{id}/work', name: 'api_commission_work_show', requirements: ['id' => Requirement::ULID], methods: ['GET'], format: 'json')]
final class ShowCommissionWorkController extends AbstractController
{
    public function __invoke(string $id, ShowCommissionWorkHandler $show): Response
    {
        return $this->json($show($id));
    }
}
