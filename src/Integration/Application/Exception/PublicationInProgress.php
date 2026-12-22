<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class PublicationInProgress extends DomainException
{
    public function __construct(string $service)
    {
        parent::__construct('integration.publication_in_progress', ['service' => $service]);
    }
}
