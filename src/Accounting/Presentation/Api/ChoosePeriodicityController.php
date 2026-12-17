<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\ChoosePeriodicity\ChoosePeriodicityHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/urssaf/periodicity', name: 'api_accounting_periodicity', methods: ['PUT'], format: 'json')]
final class ChoosePeriodicityController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] ChoosePeriodicityPayload $payload, ChoosePeriodicityHandler $choose): Response
    {
        $choose($payload->chosen());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
