<?php

declare(strict_types=1);

namespace App\Integration\Application;

interface CatalogueReading extends SalesConnector
{
    /**
     * @return iterable<ExternalLine>
     */
    public function catalogueLines(Credentials $credentials): iterable;
}
