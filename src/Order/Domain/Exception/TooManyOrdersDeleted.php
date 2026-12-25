<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class TooManyOrdersDeleted extends InvalidOrder
{
    public function __construct(int $maximum)
    {
        parent::__construct('order.too_many_deleted', ['limit' => $maximum]);
    }
}
