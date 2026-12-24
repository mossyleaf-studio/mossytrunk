<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\Preview\PreviewCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Remove\RemoveCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Save\SaveCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Show\ShowCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Tick\TickCommissionWorkHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\GetPlanning\PlanningView;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Domain\PlannedStep;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCommissions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CommissionWorkTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use CreatesCommissions;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::getContainer()->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3, 1));
    }

    public function testACommissionOverDesignWorkMovesTheReleaseByTheDaysItTakesAndNotTheStepsBefore(): void
    {
        $this->plan('Sous-bois', '2026-11-27', null, [new PlannedStep('Dessin', 3), new PlannedStep('Impression', 3, waiting: true), new PlannedStep('Photos', 4)]);
        $before = [['2026-11-15', '2026-11-18'], ['2026-11-19', '2026-11-21'], ['2026-11-22', '2026-11-26']];
        self::assertSame($before, $this->dates());
        $commission = $this->commission('Portrait');
        $input = $this->input($commission, 3, '2026-11-22');

        $preview = self::getContainer()->get(PreviewCommissionWorkHandler::class)($input);
        self::assertSame([4, '2026-11-22', '2026-11-26', false, []], [$preview->plannedDays, $preview->start, $preview->end, $preview->afterDelivery, $preview->tight]);
        self::assertSame([['Sous-bois', '2026-11-27', '2026-12-02']], array_map(static fn (array $moved): array => [$moved['name'], $moved['from'], $moved['to']], $preview->moved));
        self::assertSame($before, $this->dates());

        $this->save($input);
        self::assertSame('2026-12-02', $this->planning()->releases[0]->day);
        self::assertSame([['2026-11-15', '2026-11-18'], ['2026-11-19', '2026-11-21'], ['2026-11-27', '2026-12-01']], $this->dates());

        $this->save($input);
        self::assertSame('2026-12-02', $this->planning()->releases[0]->day);
        self::assertSame([], self::getContainer()->get(PreviewCommissionWorkHandler::class)($input)->moved);

        $this->save($this->input($commission, 3.5, '2026-11-22'));
        self::assertSame('2026-12-02', $this->planning()->releases[0]->day);
        $this->save($this->input($commission, 4, '2026-11-22'));
        self::assertSame('2026-12-03', $this->planning()->releases[0]->day);

        $this->save($this->input($commission, 1, '2026-11-22'));
        self::getContainer()->get(RemoveCommissionWorkHandler::class)($commission);
        $this->clear();
        self::assertSame('2026-12-03', $this->planning()->releases[0]->day);
        self::assertSame([], $this->planning()->commissions);
    }

    public function testACommissionDuringAWaitCostsNothingAndOnlyItsDaysOutsideTheWaitCount(): void
    {
        $this->plan('Sous-bois', '2026-11-27', null, [new PlannedStep('Impression', 7, waiting: true), new PlannedStep('Photos', 2)]);
        $commission = $this->commission('Portrait');

        $this->save($this->input($commission, 2, '2026-11-19', 0));
        self::assertSame('2026-11-27', $this->planning()->releases[0]->day);

        $this->save($this->input($commission, 4, '2026-11-22', 0));
        self::assertSame('2026-11-29', $this->planning()->releases[0]->day);
    }

    public function testAnEventReleaseKeepsItsEventStartsEarlierAndIsMarkedWhenItNoLongerFits(): void
    {
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-11-18'), new \DateTimeImmutable('2026-11-19')));
        $this->plan('Sous-bois', null, $eventId, [new PlannedStep('Dessin', 4)]);
        self::assertSame([['2026-11-12', '2026-11-15']], $this->dates());

        $input = $this->input($this->commission('Portrait'), 3, '2026-11-11');
        $preview = self::getContainer()->get(PreviewCommissionWorkHandler::class)($input);
        self::assertSame([], $preview->moved);
        self::assertSame([['Sous-bois', 'Salon']], array_map(static fn (array $tight): array => [$tight['name'], $tight['event']], $preview->tight));
        self::assertFalse($this->planning()->releases[0]->tight);

        $this->save($input);
        $release = $this->planning()->releases[0];
        self::assertSame(['2026-11-18', true], [$release->day, $release->tight]);
        self::assertSame([['2026-11-07', '2026-11-15']], $this->dates());
    }

    public function testTickedStepsNeverMoveEvenOnceTheCommissionIsDeleted(): void
    {
        $releaseId = $this->plan('Sous-bois', '2026-11-20', null, [new PlannedStep('Dessin', 2), new PlannedStep('Photos', 2)]);
        self::getContainer()->get(TickReleaseStepHandler::class)($releaseId, 'Dessin', true);
        $ticked = $this->dates()[0];
        $commission = $this->commission('Portrait');

        $this->save($this->input($commission, 2, '2026-11-17', 0));
        self::assertSame($ticked, $this->dates()[0]);
        self::assertSame('2026-11-21', $this->planning()->releases[0]->day);

        self::getContainer()->get(TickReleaseStepHandler::class)($releaseId, 'Photos', true);
        $done = $this->dates();
        self::getContainer()->get(RemoveCommissionWorkHandler::class)($commission);
        $this->clear();
        self::assertSame($done, $this->dates());
    }

    public function testThePlanningListsTheCommissionsAndTickingFreesTheDaysLeft(): void
    {
        $commission = $this->commission('Portrait');
        $this->save($this->input($commission, 3, '2026-11-09', 40, '2026-11-11'));
        $planning = $this->planning();

        self::assertSame(['kind' => 'commission', 'id' => $commission, 'title' => 'Portrait', 'customer' => 'Camille Roux', 'plannedDays' => 4, 'start' => '2026-11-10', 'end' => '2026-11-13', 'deliveryDay' => '2026-11-11', 'afterDelivery' => true, 'done' => false, 'state' => 'upcoming'], $planning->thisWeek[0]);
        self::assertSame([$planning->thisWeek[0]], $planning->commissions);

        self::mockTime('2026-11-11 18:00');
        self::getContainer()->get(TickCommissionWorkHandler::class)($commission, true);
        $this->clear();
        $shown = self::getContainer()->get(ShowCommissionWorkHandler::class)($commission);
        self::assertSame([true, '2026-11-10', '2026-11-11', false], [$shown->plan['done'] ?? null, $shown->plan['start'] ?? null, $shown->plan['end'] ?? null, $shown->plan['afterDelivery'] ?? null]);
        self::assertSame([], $this->planning()->thisWeek);

        self::getContainer()->get(TickCommissionWorkHandler::class)($commission, false);
        $this->clear();
        self::assertSame('2026-11-13', $this->planning()->commissions[0]['end']);
    }

    public function testAnUnplannedCommissionOffersTheDefaults(): void
    {
        $commission = $this->commission('Portrait');
        $shown = self::getContainer()->get(ShowCommissionWorkHandler::class)($commission);

        self::assertSame([null, 40, '2026-11-10'], [$shown->plan, $shown->defaultMargin, $shown->defaultStart]);
    }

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
