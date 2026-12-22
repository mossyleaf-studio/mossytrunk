<?php

declare(strict_types=1);

namespace App\Commission\Application\GetCommission;

use App\Commission\Application\CommissionView;
use App\Commission\Application\CommissionViews;
use App\Commission\Domain\CommissionRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetCommissionHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionViews $views,
    ) {
    }

    public function __invoke(string $commissionId): CommissionView
    {
        return $this->views->of($this->commissions->get(Ulid::fromString($commissionId)));
    }
}
