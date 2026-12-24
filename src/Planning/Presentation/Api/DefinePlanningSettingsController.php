<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/planning-settings', name: 'api_planning_settings_define', methods: ['PUT'], format: 'json')]
final class DefinePlanningSettingsController extends AbstractController
{
    public function __invoke(#[MapRequestPayload] PlanningSettingsPayload $payload, DefinePlanningSettingsHandler $define): Response
    {
        $define(new DefinePlanningSettings($payload->toSteps(), $payload->readyDaysBefore, $payload->restDay, $payload->commissionMargin));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
