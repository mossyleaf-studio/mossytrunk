<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

final class ServiceNotConnected extends ServiceUnavailable
{
    public function __construct(string $label)
    {
        parent::__construct('integration.service_not_connected', ['service' => $label]);
    }
}
