<?php

declare(strict_types=1);

namespace App\Commission\Application\GetCommission;

use App\Commission\Application\CommissionView;
use App\Commission\Domain\CommissionRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetCommissionHandler
{
    public function __construct(private CommissionRepository $commissions)
    {
    }

    public function __invoke(string $commissionId): CommissionView
    {
        return CommissionView::of($this->commissions->get(Ulid::fromString($commissionId)));
    }
}
