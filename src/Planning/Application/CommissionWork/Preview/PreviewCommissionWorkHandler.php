<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Preview;

use App\Planning\Application\CommissionWork\CommissionRescheduling;
use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Shared\Domain\BusinessTime;

final readonly class PreviewCommissionWorkHandler
{
    public function __construct(
        private PlannedCommission $commissions,
        private CommissionRescheduling $rescheduling,
    ) {
    }

    public function __invoke(CommissionWorkInput $input): CommissionWorkPreview
    {
        $planned = $this->commissions->planned($input);
        $impact = $this->rescheduling->replacing($planned->commissionId(), $planned);

        return new CommissionWorkPreview(
            $planned->plannedDays(),
            BusinessTime::day($impact->schedule->startOf($planned)),
            BusinessTime::day($impact->schedule->endOf($planned)),
            $impact->schedule->endsAfterDelivery($planned),
            $impact->moved(),
            $impact->tight(),
        );
    }
}
