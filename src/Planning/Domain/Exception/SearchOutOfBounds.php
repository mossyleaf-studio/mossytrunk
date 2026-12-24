<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class SearchOutOfBounds extends InvalidPlanning
{
    public function __construct()
    {
        parent::__construct('planning.search_out_of_bounds');
    }
}
