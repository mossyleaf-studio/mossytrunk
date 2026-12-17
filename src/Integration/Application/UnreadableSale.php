<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class UnreadableSale
{
    public function __construct(public string $reference)
    {
    }
}
