<?php

declare(strict_types=1);

namespace App\Integration\Application\ConfigureConnection;

use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;

final readonly class ConnectionSettings
{
    /**
     * @param array<string, string|null> $fields
     */
    public function __construct(
        public string $service,
        public array $fields,
        public ?SalesContext $salesContext = null,
        public ?UnknownItems $unknownItems = null,
    ) {
    }
}
