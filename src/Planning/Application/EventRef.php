<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Event\Domain\Event;

final class EventRef
{
    /**
     * @return array{id: string, name: string, start: string, end: string, status: string, approximate: bool}
     */
    public static function of(Event $event): array
    {
        return [
            'id' => (string) $event->id(),
            'name' => $event->name(),
            'start' => $event->period()->start()->format('Y-m-d'),
            'end' => $event->period()->end()->format('Y-m-d'),
            'status' => $event->status()->value,
            'approximate' => $event->isApproximate(),
        ];
    }
}
