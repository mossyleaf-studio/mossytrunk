<?php

declare(strict_types=1);

namespace App\Application\Reporting;

interface CatalogueAlerts
{
    public function counts(): CatalogueAlertCounts;
}
