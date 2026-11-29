<?php

declare(strict_types=1);

namespace App\Domain\Planning\Exception;

final class UnknownRestDay extends InvalidPlanning
{
    public function __construct(int $day)
    {
        parent::__construct('planning.unknown_rest_day', ['day' => $day]);
    }
}
