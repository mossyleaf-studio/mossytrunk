<?php

declare(strict_types=1);

namespace App\Reference\Presentation\Api;

use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormat;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormatHandler;
use App\Reference\Domain\ReferenceKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;

#[Route('/api/references/formats/{kind}', name: 'api_reference_format_change', requirements: ['kind' => new EnumRequirement(ReferenceKind::class)], methods: ['PUT'], format: 'json')]
final class ChangeReferenceFormatController extends AbstractController
{
    public function __invoke(ReferenceKind $kind, #[MapRequestPayload] ChangeReferenceFormatPayload $payload, ChangeReferenceFormatHandler $change): JsonResponse
    {
        return $this->json(['renamed' => $change(new ChangeReferenceFormat($kind, $payload->template, $payload->applyToExisting))]);
    }
}
