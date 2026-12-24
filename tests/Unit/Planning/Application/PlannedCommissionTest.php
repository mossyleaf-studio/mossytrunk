<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\CommissionNames;
use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\Exception\CommissionNotPlanned;
use App\Shared\Application\WorkspaceContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class PlannedCommissionTest extends TestCase
{
    public function testACommissionWithoutPlannedWorkHasNoneToGet(): void
    {
        $names = self::createStub(CommissionNames::class);
        $names->method('of')->willReturn(['c' => ['title' => 'Portrait', 'customer' => 'Camille']]);
        $commissions = new PlannedCommission($names, self::createStub(CommissionPlanRepository::class), self::createStub(WorkspaceContext::class));

        $this->expectException(CommissionNotPlanned::class);
        $commissions->get(new Ulid());
    }
}
