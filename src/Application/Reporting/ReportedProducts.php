<?php

declare(strict_types=1);

namespace App\Application\Reporting;

use App\Domain\Reporting\ReportedProduct;

interface ReportedProducts
{
    /**
     * @return list<ReportedProduct>
     */
    public function articles(): array;
}
