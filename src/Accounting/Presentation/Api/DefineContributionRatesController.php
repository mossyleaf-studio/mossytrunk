<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\DefineContributionRates\DefineContributionRatesHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/contribution-rates', name: 'api_accounting_define_contribution_rates', methods: ['PUT'], format: 'json')]
final class DefineContributionRatesController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ContributionRatesPayload $payload, DefineContributionRatesHandler $define): Response
    {
        $define($payload->byYear());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
