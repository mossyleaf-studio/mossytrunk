<?php

declare(strict_types=1);

namespace App\Reporting\Application;

final readonly class CatalogueAlertCounts
{
    public function __construct(
        public KindAlerts $article,
        public KindAlerts $supply,
    ) {
    }
}
