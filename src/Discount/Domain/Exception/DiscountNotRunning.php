<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

final class DiscountNotRunning extends InvalidDiscountRule
{
    public function __construct(string $name)
    {
        parent::__construct('discount.not_running', ['name' => $name]);
    }
}
