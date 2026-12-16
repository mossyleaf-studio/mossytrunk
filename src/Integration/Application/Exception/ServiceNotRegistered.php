<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

final class ServiceNotRegistered extends ServiceUnavailable
{
    public function __construct(string $service)
    {
        parent::__construct('integration.service_not_registered', ['service' => $service]);
    }
}
