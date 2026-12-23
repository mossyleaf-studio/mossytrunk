<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew\Exception;

use App\Planning\Domain\SyncFailure;

final class MossyDewRefused extends MossyDewFailure
{
    public function __construct()
    {
        parent::__construct('planning.mossydew_refused');
    }

    public function kind(): SyncFailure
    {
        return SyncFailure::Refused;
    }
}
