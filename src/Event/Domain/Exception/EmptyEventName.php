<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class EmptyEventName extends InvalidEvent
{
    public function __construct()
    {
        parent::__construct('event.empty_name');
    }
}
