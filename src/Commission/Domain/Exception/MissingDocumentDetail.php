<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

use App\Commission\Domain\MissingDetail;

final class MissingDocumentDetail extends InvalidCommission
{
    public function __construct(MissingDetail $detail)
    {
        parent::__construct('commission.missing_detail', ['detail' => $detail->value]);
    }
}
