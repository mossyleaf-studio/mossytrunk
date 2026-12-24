<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\Save\SaveCommissionWorkHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\GetPlanning\PlanningView;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Domain\PlannedStep;

trait PlansCommissionWork
{
    use CreatesCommissions;

    private function commission(string $title): string
    {
        return self::createCommission(self::createCustomer(), $title, 100, '2026-11-01');
    }

    private function input(string $commissionId, float $days, string $start, int $margin = 40, ?string $delivery = null): CommissionWorkInput
    {
        return new CommissionWorkInput($commissionId, $days, $margin, new \DateTimeImmutable($start), null === $delivery ? null : new \DateTimeImmutable($delivery));
    }

    private function save(CommissionWorkInput $input): void
    {
        self::getContainer()->get(SaveCommissionWorkHandler::class)($input);
        $this->clear();
    }

    /**
     * @param list<PlannedStep> $steps
     */
    private function plan(string $name, ?string $day, ?string $eventId, array $steps): string
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)($name, null);
        $releaseId = self::getContainer()->get(PlanCollectionReleaseHandler::class)(new PlanCollectionRelease($collectionId, null === $day ? null : new \DateTimeImmutable($day), $eventId, $steps));
        $this->clear();

        return (string) $releaseId;
    }

    /**
     * @return list<array{string, string}>
     */
    private function dates(): array
    {
        return array_map(static fn (array $step): array => [$step['start'], $step['end']], $this->planning()->releases[0]->steps);
    }

    private function planning(): PlanningView
    {
        return self::getContainer()->get(GetPlanningHandler::class)();
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
