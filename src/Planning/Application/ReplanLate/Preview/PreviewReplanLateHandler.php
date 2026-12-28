<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate\Preview;

use App\Planning\Application\ReplanLate\LateReplanning;
use App\Planning\Application\ReplanLate\Replan;
use App\Planning\Application\ReplanLate\ReplanOption;

final readonly class PreviewReplanLateHandler
{
    public function __construct(private LateReplanning $replanning)
    {
    }

    /**
     * @param array<string, ?string> $choices the event or plain day chosen, by release id
     */
    public function __invoke(array $choices): ReplanLatePreview
    {
        return new ReplanLatePreview(array_map(static fn (Replan $replan): array => [
            'id' => $replan->view->id,
            'owner' => $replan->view->owner,
            'from' => $replan->view->day,
            'fromEvent' => $replan->view->event['name'] ?? null,
            'fromStatus' => $replan->view->event['status'] ?? null,
            'fromApproximate' => $replan->view->event['approximate'] ?? false,
            'to' => $replan->target?->day->format('Y-m-d'),
            'toEvent' => $replan->target?->event,
            'toStatus' => $replan->target?->status,
            'toApproximate' => true === $replan->target?->approximate,
            'options' => array_map(static fn (ReplanOption $option): array => $option->view(), $replan->options),
        ], $this->replanning->of($choices)));
    }
}
