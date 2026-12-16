<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class EmptyCatalogue extends DomainException
{
    public function __construct(string $service)
    {
        parent::__construct('integration.empty_catalogue', ['service' => $service]);
    }
}
