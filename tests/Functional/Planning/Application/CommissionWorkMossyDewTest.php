<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\Save\SaveCommissionWorkHandler;
use App\Planning\Domain\PlannedStep;
use App\Tests\Support\CreatesCommissions;
use App\Tests\Support\SyncsMossyDew;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CommissionWorkMossyDewTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesCommissions;
    use SyncsMossyDew;

    public function testTheTasksFollowTheDesignStepsACommissionMovesAndTheCommissionIsNoTask(): void
    {
        $user = self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::withoutRestDay();
        self::linkMossyDew($user, 'mdp_alice');
        self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();

        $commission = self::createCommission(self::createCustomer(), 'Portrait', 100, '2026-11-01');
        self::getContainer()->get(SaveCommissionWorkHandler::class)(new CommissionWorkInput($commission, 3, 0, new \DateTimeImmutable('2026-11-18'), null));
        self::sync();

        $tasks = self::remoteTasks('mdp_alice');
        self::assertSame(['Croquis · Collection Forêt'], array_keys($tasks));
        self::assertSame(['2026-11-21', '2026-11-22'], [$tasks['Croquis · Collection Forêt']->content->plannedOn, $tasks['Croquis · Collection Forêt']->content->dueOn]);
    }
}
