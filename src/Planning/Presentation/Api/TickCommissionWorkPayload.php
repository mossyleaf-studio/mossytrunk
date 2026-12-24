<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

final readonly class TickCommissionWorkPayload
{
    public function __construct(public bool $done)
    {
    }
}
