<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class ContributionRateOutOfRange extends DomainException
{
    public function __construct()
    {
        parent::__construct('shared.contribution_rate_out_of_range');
    }
}
