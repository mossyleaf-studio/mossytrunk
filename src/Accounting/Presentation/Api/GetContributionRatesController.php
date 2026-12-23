<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\GetContributionRates\GetContributionRatesHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/contribution-rates', name: 'api_accounting_contribution_rates', methods: ['GET'], format: 'json')]
final class GetContributionRatesController extends AbstractController
{
    public function __invoke(GetContributionRatesHandler $getRates): JsonResponse
    {
        return $this->json(['years' => $getRates()]);
    }
}
