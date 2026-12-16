<?php

declare(strict_types=1);

namespace App\Shared\Application;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class OwnTransaction
{
    public function __construct(public string $reason)
    {
    }
}
