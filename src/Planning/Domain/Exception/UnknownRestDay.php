<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class UnknownRestDay extends InvalidPlanning
{
    public function __construct(int $day)
    {
        parent::__construct('planning.unknown_rest_day', ['day' => $day]);
    }
}
