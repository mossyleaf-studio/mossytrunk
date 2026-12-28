<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class NegativeEventFigure extends InvalidEvent
{
    public function __construct()
    {
        parent::__construct('event.negative_figure');
    }
}
