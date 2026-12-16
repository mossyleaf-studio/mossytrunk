<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Reporting\Domain\ReportedProduct;

interface ReportedProducts
{
    /**
     * @return list<ReportedProduct>
     */
    public function articles(): array;
}
