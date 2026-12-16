<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

final class ServiceLacksCapability extends ServiceUnavailable
{
    public function __construct(string $label, string $capability)
    {
        parent::__construct('integration.lacks.'.$capability, ['service' => $label]);
    }
}
