<?php

declare(strict_types=1);

namespace App\Reporting\Application;

interface CatalogueAlerts
{
    public function counts(): CatalogueAlertCounts;
}
