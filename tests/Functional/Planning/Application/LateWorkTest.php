<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\PlanRestock\PlanRestock;
use App\Planning\Application\PlanRestock\PlanRestockHandler;
use App\Planning\Application\ReplanLate\Apply\ReplanLateHandler;
use App\Planning\Application\ReplanLate\Preview\PreviewReplanLateHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Domain\Exception\ReleaseMomentNotChosen;
use App\Planning\Domain\PlannedStep;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\PlansCommissionWork;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class LateWorkTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use PlansCommissionWork;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::mockTime('2026-11-02 10:00');
        self::getContainer()->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3, 1));
    }

    public function testWorkIsOverdueFromTheFourthDayUntilItsLastLateStepIsTicked(): void
    {
        $releaseId = $this->plan('Sous-bois', '2026-12-20', null, [new PlannedStep('Dessin', 1)]);
        $this->tick($releaseId, 'Dessin');
        $lateId = $this->plan('Rivière', '2026-11-07', null, [new PlannedStep('Croquis', 1), new PlannedStep('Encrage', 2)]);

        $this->at('2026-11-07 10:00');
        self::assertSame([], $this->planning()->overdue);

        $this->at('2026-11-08 10:00');
        $overdue = $this->planning()->overdue;
        self::assertSame([['collection', $lateId, 'Rivière', 4]], array_map(static fn (array $item): array => [$item['kind'], $item['id'], $item['name'], $item['daysLate']], $overdue));
        self::assertSame([['label' => 'Croquis', 'daysLate' => 4], ['label' => 'Encrage', 'daysLate' => 2]], $overdue[0]['steps']);

        $this->tick($lateId, 'Croquis');
        self::assertSame([['label' => 'Encrage', 'daysLate' => 2]], $this->planning()->overdue[0]['steps']);

        $this->tick($lateId, 'Encrage');
        self::assertSame([], $this->planning()->overdue);
    }

    public function testALateCommissionAndARestockNotOrderedAreOverdue(): void
    {
        $this->save($this->input($this->commission('Portrait'), 1, '2026-11-04', 0));
        $eventId = $this->event('Salon', '2026-12-05');
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        self::getContainer()->get(PlanRestockHandler::class)(new PlanRestock($supplierId, 'holo', $eventId, 28));
        $this->clear();

        $this->at('2026-11-07 10:00');
        self::assertSame([], $this->planning()->overdue);

        $this->at('2026-11-08 10:00');
        self::assertSame([['commission', 'Portrait', 4], ['restock', 'Imprimerie', 4]], array_map(static fn (array $item): array => [$item['kind'], $item['name'], $item['daysLate']], $this->planning()->overdue));
        self::assertSame([null, 'Salon'], array_column($this->planning()->overdue, 'event'));

        $this->at('2026-11-10 10:00');
        self::assertSame([['commission', 'Portrait', 6], ['restock', 'Imprimerie', 6]], array_map(static fn (array $item): array => [$item['kind'], $item['name'], $item['daysLate']], $this->planning()->overdue));
    }

    public function testReplanningAPlainDayPlacesTheStepsLeftFromTodayAndReadsAsPreviewed(): void
    {
        $releaseId = $this->plan('Sous-bois', '2026-11-07', null, [new PlannedStep('Croquis', 1), new PlannedStep('Dessin', 2), new PlannedStep('Impression', 3, waiting: true), new PlannedStep('Photos', 1)]);
        $this->tick($releaseId, 'Croquis');
        $this->save($this->input($this->commission('Portrait'), 2, '2026-11-12', 0));

        $this->at('2026-11-09 10:00');
        self::assertSame([$releaseId], array_column($this->planning()->overdue, 'id'));
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null])->releases;
        self::assertSame(['2026-11-07', '2026-11-16', []], [$preview[0]['from'], $preview[0]['to'], $preview[0]['options']]);
        self::assertSame('2026-11-07', $this->planning()->releases[0]->day);
        $ticked = $this->dates()[0];

        $this->replan([$releaseId => null]);

        $release = $this->planning()->releases[0];
        self::assertSame(['2026-11-16', [], []], [$release->day, $this->planning()->overdue, $this->planning()->late]);
        self::assertSame([true, false, false, false], array_column($release->steps, 'done'));
        self::assertSame(['Croquis', 'Dessin', 'Impression', 'Photos'], array_column($release->steps, 'label'));
        self::assertSame($ticked, $this->dates()[0]);
        self::assertSame([['2026-11-10', '2026-11-11'], ['2026-11-12', '2026-11-14'], ['2026-11-15', '2026-11-15']], \array_slice($this->dates(), 1));
    }

    public function testAnEventReleaseStaysOnItsEventWhenTheStepsLeftStillFit(): void
    {
        $eventId = $this->event('Salon', '2026-11-28');
        $releaseId = $this->plan('Sous-bois', null, $eventId, [new PlannedStep('Dessin', 2), new PlannedStep('Photos', 2)]);
        $this->save($this->input($this->commission('Portrait'), 1, '2026-12-20', 0));
        $this->tick($releaseId, 'Photos');

        $this->at('2026-11-23 10:00');
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null])->releases;
        self::assertSame(['2026-11-28', '2026-11-28', 'Salon', []], [$preview[0]['from'], $preview[0]['to'], $preview[0]['toEvent'], $preview[0]['options']]);
    }

    public function testAnEventReleaseThatNoLongerFitsMovesOnlyWhereTheUserChooses(): void
    {
        $missed = $this->event('Manqué', '2026-11-12');
        $releaseId = $this->plan('Sous-bois', null, $missed, [new PlannedStep('Dessin', 4)]);
        $tooSoon = $this->event('Trop tôt', '2026-11-18');
        $later = $this->event('Plus tard', '2026-12-05');
        $plain = $this->plan('Rivière', '2026-11-08', null, [new PlannedStep('Encrage', 1)]);

        $this->at('2026-11-13 10:00');
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null, $plain => null])->releases;
        self::assertSame([null, null], [$preview[0]['to'], $preview[0]['toEvent']]);
        self::assertSame([$later, 'day'], array_column($preview[0]['options'], 'choice'));
        self::assertSame(['2026-12-05', '2026-11-18'], array_column($preview[0]['options'], 'day'));

        foreach ([null, $tooSoon] as $choice) {
            try {
                $this->replan([$plain => null, $releaseId => $choice]);
                self::fail('An event release was moved without a choice that fits.');
            } catch (ReleaseMomentNotChosen) {
            }
        }
        $this->clear();
        self::assertSame(['2026-11-08', '2026-11-12'], array_column($this->planning()->releases, 'day'));

        $this->replan([$releaseId => $later, $plain => null]);
        $releases = array_column(array_map(static fn ($release): array => [$release->id, $release], $this->planning()->releases), 1, 0);
        self::assertSame(['2026-12-05', 'Plus tard'], [$releases[$releaseId]->day, $releases[$releaseId]->event['name'] ?? null]);
        self::assertSame(['2026-11-13', '2026-11-17'], [$releases[$releaseId]->steps[0]['start'], $releases[$releaseId]->steps[0]['end']]);
        self::assertSame('2026-11-14', $releases[$plain]->day);
        self::assertSame([], $this->planning()->overdue);
    }

    public function testACommissionAfterReplanningWarnsThatTheReleaseNoLongerFits(): void
    {
        $eventId = $this->event('Salon', '2026-11-28');
        $releaseId = $this->plan('Sous-bois', null, $eventId, [new PlannedStep('Dessin', 2), new PlannedStep('Photos', 2)]);
        $this->at('2026-11-13 10:00');
        $this->replan([$releaseId => null]);
        self::assertFalse($this->planning()->releases[0]->tight);

        $this->save($this->input($this->commission('Portrait'), 8, '2026-11-17', 0));

        self::assertSame([['2026-11-12', '2026-11-13'], ['2026-11-14', '2026-11-15']], $this->dates());
        self::assertTrue($this->planning()->releases[0]->tight);
    }

    public function testAPastReleaseIsOverdueWhileAStepIsLeft(): void
    {
        $releaseId = $this->plan('Sous-bois', '2026-11-05', null, [new PlannedStep('Dessin', 1)]);

        $this->at('2026-11-06 10:00');
        self::assertSame([$releaseId], array_column($this->planning()->overdue, 'id'));

        $this->tick($releaseId, 'Dessin');
        self::assertSame([], $this->planning()->overdue);
        self::assertSame([], self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null])->releases);
    }

    public function testEveryLateItemOfAKindIsListed(): void
    {
        $this->tick($this->plan('Été', '2026-11-05', null, [new PlannedStep('Dessin', 1)]), 'Dessin');
        $this->plan('Sous-bois', '2026-11-07', null, [new PlannedStep('Dessin', 1)]);
        $this->plan('Rivière', '2026-11-07', null, [new PlannedStep('Dessin', 1)]);
        $this->save($this->input($this->commission('Portrait'), 1, '2026-11-03', 0));
        $this->save($this->input($this->commission('Fresque'), 1, '2026-11-04', 0));
        $eventId = $this->event('Salon', '2026-12-05');
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        self::getContainer()->get(PlanRestockHandler::class)(new PlanRestock($supplierId, 'holo', $eventId, 28));
        self::getContainer()->get(PlanRestockHandler::class)(new PlanRestock($supplierId, 'mates', $eventId, 29));

        $this->at('2026-11-20 10:00');

        self::assertSame(['collection', 'collection', 'commission', 'commission', 'restock', 'restock'], array_column($this->planning()->overdue, 'kind'));
    }

    private function at(string $now): void
    {
        self::mockTime($now);
        $this->clear();
    }

    private function tick(string $releaseId, string $step): void
    {
        self::getContainer()->get(TickReleaseStepHandler::class)($releaseId, $step, true);
        $this->clear();
    }

    private function event(string $name, string $day): string
    {
        return (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent($name, 'Lyon', new \DateTimeImmutable($day), new \DateTimeImmutable($day)));
    }

    /**
     * @param array<string, ?string> $choices
     */
    private function replan(array $choices): void
    {
        self::getContainer()->get(ReplanLateHandler::class)($choices);
        $this->clear();
    }
}
