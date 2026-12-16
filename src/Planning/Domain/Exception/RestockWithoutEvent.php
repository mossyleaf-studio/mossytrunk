<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class RestockWithoutEvent extends InvalidPlanning
{
    public function __construct()
    {
        parent::__construct('planning.restock_without_event');
    }
}
