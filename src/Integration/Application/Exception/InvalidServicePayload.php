<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

final class InvalidServicePayload extends ServiceUnavailable
{
    public function __construct(string $label, string $field)
    {
        parent::__construct('integration.invalid_service_payload', ['service' => $label, 'field' => $field]);
    }
}
