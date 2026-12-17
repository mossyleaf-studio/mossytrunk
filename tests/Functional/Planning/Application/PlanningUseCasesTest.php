<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\DeleteCollection\DeleteCollectionHandler;
use App\Design\Application\DeleteDesign\DeleteDesignHandler;
use App\Design\Application\UpdateCollection\UpdateCollectionHandler;
use App\Design\Application\UpdateDesign\UpdateDesign;
use App\Design\Application\UpdateDesign\UpdateDesignHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Planning\Application\CancelRelease\CancelReleaseHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\GetDesignRelease\GetDesignReleaseHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\GetPlanning\PlanningView;
use App\Planning\Application\GetPlanningSettings\GetPlanningSettingsHandler;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\PlanDesignRelease\PlanDesignRelease;
use App\Planning\Application\PlanDesignRelease\PlanDesignReleaseHandler;
use App\Planning\Application\PlanRestock\PlanRestock;
use App\Planning\Application\PlanRestock\PlanRestockHandler;
use App\Planning\Application\ReleaseView;
use App\Planning\Application\ReplanRelease\ReplanRelease;
use App\Planning\Application\ReplanRelease\ReplanReleaseHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Domain\Exception\DayAndEvent;
use App\Planning\Domain\Exception\ReleaseAlreadyPlanned;
use App\Planning\Domain\PlannedStep;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\UpdateSupplier\UpdateSupplier;
use App\Purchasing\Application\UpdateSupplier\UpdateSupplierHandler;
use App\Shared\Domain\Exception\NegativeReadyMargin;
use App\Shared\Domain\Exception\NotFound;
use App\Tests\Support\ActsAsUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class PlanningUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        $this->defineSettings([], 3, null);
    }

    public function testThePlanningSettingsAreDefinedThenRedefined(): void
    {
        $get = self::getContainer()->get(GetPlanningSettingsHandler::class);

        self::assertSame([[], 3, null], [$get()->steps, $get()->readyDaysBefore, $get()->restDay]);

        $this->defineSettings([new PlannedStep(' Dessins ', 5), new PlannedStep('Impression', 3)], 5, 7);
        $this->clear();
        self::assertSame([[['label' => 'Dessins', 'days' => 5, 'perDesign' => false, 'waiting' => false], ['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => false]], 5, 7], [$get()->steps, $get()->readyDaysBefore, $get()->restDay]);

        $this->defineSettings([new PlannedStep('Photos', 2)], 0);
        $this->clear();
        self::assertSame([[['label' => 'Photos', 'days' => 2, 'perDesign' => false, 'waiting' => false]], 0], [$get()->steps, $get()->readyDaysBefore]);
    }

    public function testANegativeDefaultMarginIsRefused(): void
    {
        $this->expectException(NegativeReadyMargin::class);
        $this->defineSettings([], -1);
    }

    public function testACollectionIsPlannedOnADay(): void
    {
        $collectionId = $this->collection('Sous-bois');

        $releaseId = $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, [
            new PlannedStep('Dessins', 5),
            new PlannedStep('Impression', 3),
        ]));
        $this->clear();

        $release = $this->releases()[0];
        self::assertSame($releaseId, $release->id);
        self::assertSame(['kind' => 'collection', 'id' => $collectionId, 'name' => 'Sous-bois'], $release->owner);
        self::assertSame('2026-11-20', $release->day);
        self::assertNull($release->event);
        self::assertFalse($release->past);
        self::assertSame([
            ['label' => 'Dessins', 'days' => 5, 'perDesign' => false, 'waiting' => false, 'duration' => 5, 'done' => false, 'start' => '2026-11-12', 'end' => '2026-11-16', 'state' => 'upcoming'],
            ['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'duration' => 3, 'done' => false, 'start' => '2026-11-17', 'end' => '2026-11-19', 'state' => 'upcoming'],
        ], $release->steps);
    }

    public function testAReleaseOnAnEventFollowsItsReschedule(): void
    {
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), null, $eventId, [new PlannedStep('Impression', 3)]));
        $this->clear();

        $release = $this->releases()[0];
        self::assertSame(['id' => $eventId, 'name' => 'Marché de Noël'], $release->event);
        self::assertSame('2026-12-05', $release->day);
        self::assertSame(['2026-11-30', '2026-12-02'], [$release->steps[0]['start'], $release->steps[0]['end']]);

        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-12'), new \DateTimeImmutable('2026-12-13')));
        $this->clear();

        $release = $this->releases()[0];
        self::assertSame('2026-12-12', $release->day);
        self::assertSame(['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'duration' => 3, 'done' => false, 'start' => '2026-12-07', 'end' => '2026-12-09', 'state' => 'upcoming'], $release->steps[0]);
    }

    public function testThePlanningShowsTheNewNamesOnceTheOtherContextsAreRenamed(): void
    {
        $eventId = $this->event();
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $collectionId = $this->collection('Sous-bois');
        $designId = $this->design('Héron');
        $this->planCollection(new PlanCollectionRelease($collectionId, null, $eventId, [new PlannedStep('Impression', 3)]));
        $this->planDesign(new PlanDesignRelease($designId, null, $eventId, [new PlannedStep('Photos', 1)]));
        self::getContainer()->get(PlanRestockHandler::class)(new PlanRestock($supplierId, null, $eventId, 5));
        $this->clear();

        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Salon d\'hiver', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        self::getContainer()->get(UpdateSupplierHandler::class)(new UpdateSupplier($supplierId, 'Imprimerie du Rhône'));
        self::getContainer()->get(UpdateCollectionHandler::class)($collectionId, 'Forêt', null);
        self::getContainer()->get(UpdateDesignHandler::class)(new UpdateDesign($designId, 'Renard'));
        $this->clear();

        $planning = $this->planning();
        $owners = array_map(static fn (ReleaseView $release): array => [$release->owner['name'], $release->event['name'] ?? null], $planning->releases);
        sort($owners);
        self::assertSame([['Forêt', 'Salon d\'hiver'], ['Renard', 'Salon d\'hiver']], $owners);
        self::assertSame('Imprimerie du Rhône', $planning->restocks[0]->supplier['name']);
        self::assertSame('Salon d\'hiver', $planning->restocks[0]->event['name'] ?? null);
    }

    public function testAReleaseOnAnEventEndsOnItsReadyByDayWhateverItsMargin(): void
    {
        $this->defineSettings([], 5);
        $eventId = $this->event();
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), null, $eventId, [new PlannedStep('Impression', 3)]));
        $this->clear();

        self::assertSame(['2026-11-28', '2026-11-30'], [$this->releases()[0]->steps[0]['start'], $this->releases()[0]->steps[0]['end']]);

        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06'), 0));
        $this->clear();

        self::assertSame(['2026-12-03', '2026-12-05'], [$this->releases()[0]->steps[0]['start'], $this->releases()[0]->steps[0]['end']]);
    }

    public function testAReleaseOnADayIgnoresTheMargin(): void
    {
        $this->defineSettings([], 5);
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Impression', 3)]));
        $this->clear();

        self::assertSame(['2026-11-17', '2026-11-19'], [$this->releases()[0]->steps[0]['start'], $this->releases()[0]->steps[0]['end']]);
    }

    public function testThePlanningTellsTodayAndTheEventsNotOverYet(): void
    {
        $schedule = self::getContainer()->get(ScheduleEventHandler::class);
        $schedule(new ScheduleEvent('Salon passé', 'Lyon', new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2026-11-02')));
        $ongoing = (string) $schedule(new ScheduleEvent('Salon en cours', 'Lyon', new \DateTimeImmutable('2026-11-08'), new \DateTimeImmutable('2026-11-09')));
        $christmas = (string) $schedule(new ScheduleEvent('Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06'), 1));
        $this->clear();

        $planning = $this->planning();

        self::assertSame('2026-11-09', $planning->today);
        self::assertSame([
            ['id' => $ongoing, 'name' => 'Salon en cours', 'start' => '2026-11-08', 'end' => '2026-11-09', 'readyBy' => '2026-11-05', 'readyDaysBefore' => 3],
            ['id' => $christmas, 'name' => 'Marché de Noël', 'start' => '2026-12-05', 'end' => '2026-12-06', 'readyBy' => '2026-12-04', 'readyDaysBefore' => 1],
        ], $planning->events);

        self::actAsMemberOf('Autre atelier');
        self::assertSame([], $this->planning()->events);
    }

    public function testAnOwnerHasOneReleaseOnly(): void
    {
        $collectionId = $this->collection('Sous-bois');
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, []));

        $this->expectExceptionObject(new ReleaseAlreadyPlanned('Sous-bois'));
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-12-20'), null, []));
    }

    public function testAReleaseIsReplannedOnAnotherMomentAndSteps(): void
    {
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Dessins', 5)]));

        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($releaseId, null, $eventId, [
            new PlannedStep('Photos', 2, done: true),
            new PlannedStep('Annonce', 1),
        ]));
        $this->clear();

        $release = $this->releases()[0];
        self::assertSame('2026-12-05', $release->day);
        self::assertSame(['id' => $eventId, 'name' => 'Marché de Noël'], $release->event);
        self::assertSame([
            ['label' => 'Photos', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'duration' => 2, 'done' => true, 'start' => '2026-11-30', 'end' => '2026-12-01', 'state' => 'done'],
            ['label' => 'Annonce', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'duration' => 1, 'done' => false, 'start' => '2026-12-02', 'end' => '2026-12-02', 'state' => 'upcoming'],
        ], $release->steps);
    }

    public function testAReleaseIsCancelled(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, []));

        self::getContainer()->get(CancelReleaseHandler::class)($releaseId);
        $this->clear();

        self::assertSame([], $this->releases());
    }

    public function testAStepIsTickedThenUnticked(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Dessins', 5)]));
        $tick = self::getContainer()->get(TickReleaseStepHandler::class);

        $tick($releaseId, 'Dessins', true);
        $this->clear();
        self::assertSame([true, 'done'], [$this->releases()[0]->steps[0]['done'], $this->releases()[0]->steps[0]['state']]);

        $tick($releaseId, 'Dessins', false);
        $this->clear();
        self::assertFalse($this->releases()[0]->steps[0]['done']);
    }

    public function testADesignInheritsItsCollectionReleaseUnlessItHasItsOwn(): void
    {
        $collectionId = $this->collection('Sous-bois');
        $fern = $this->design('Fougère', $collectionId);
        $heron = $this->design('Héron');
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, []));
        $get = self::getContainer()->get(GetDesignReleaseHandler::class);
        $this->clear();

        $inherited = $get($fern);
        self::assertTrue($inherited->inherited);
        self::assertSame(['kind' => 'collection', 'id' => $collectionId, 'name' => 'Sous-bois'], $inherited->release?->owner);

        $this->planDesign(new PlanDesignRelease($fern, new \DateTimeImmutable('2026-12-01'), null, []));
        $this->clear();
        $own = $get($fern);
        self::assertFalse($own->inherited);
        self::assertSame(['kind' => 'design', 'id' => $fern, 'name' => 'Fougère'], $own->release?->owner);
        self::assertSame('2026-12-01', $own->release->day);

        $standalone = $get($heron);
        self::assertNull($standalone->release);
        self::assertFalse($standalone->inherited);
    }

    public function testAPerDesignStepLastsItsDaysForEachDesignOfTheCollection(): void
    {
        $collectionId = $this->collection('Sous-bois');
        $fern = $this->design('Fougère', $collectionId);
        $this->design('Mousse', $collectionId);
        $this->design('Lichen', $collectionId);
        $steps = [new PlannedStep('Croquis', 0.5, perDesign: true, waiting: false), new PlannedStep('Impression', 2)];
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, $steps));
        $this->clear();

        self::assertSame([
            ['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false, 'duration' => 1.5, 'done' => false, 'start' => '2026-11-16', 'end' => '2026-11-17', 'state' => 'upcoming'],
            ['label' => 'Impression', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'duration' => 2, 'done' => false, 'start' => '2026-11-18', 'end' => '2026-11-19', 'state' => 'upcoming'],
        ], $this->releases()[0]->steps);
        self::assertSame($this->releases()[0]->steps, self::getContainer()->get(GetDesignReleaseHandler::class)($fern)->release?->steps);

        $this->planDesign(new PlanDesignRelease($fern, new \DateTimeImmutable('2026-11-20'), null, $steps));
        $this->clear();

        $own = self::getContainer()->get(GetDesignReleaseHandler::class)($fern)->release;
        self::assertSame([0.5, '2026-11-17'], [$own?->steps[0]['duration'], $own?->steps[0]['start']]);
    }

    public function testThePlanningGroupsTheStepsLeftToDo(): void
    {
        $woods = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [
            new PlannedStep('Dessins', 5),
            new PlannedStep('Impression', 3),
            new PlannedStep('Photos', 2),
            new PlannedStep('Annonce', 1),
        ]));
        $fern = $this->design('Fougère');
        $fernRelease = $this->planDesign(new PlanDesignRelease($fern, new \DateTimeImmutable('2026-11-10'), null, [
            new PlannedStep('Croquis', 2, done: true),
            new PlannedStep('Encrage', 1),
            new PlannedStep('Vernis', 1),
        ]));
        $this->planDesign(new PlanDesignRelease($this->design('Mousse'), new \DateTimeImmutable('2026-11-01'), null, [new PlannedStep('Tirage', 2)]));
        $this->clear();

        $planning = $this->planning();

        self::assertSame([
            ['kind' => 'step', 'label' => 'Encrage', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'duration' => 1, 'done' => false, 'start' => '2026-11-08', 'end' => '2026-11-08', 'state' => 'late', 'release' => ['id' => $fernRelease, 'day' => '2026-11-10'], 'owner' => ['kind' => 'design', 'id' => $fern, 'name' => 'Fougère']],
        ], $planning->late);
        self::assertSame(['Vernis', 'Dessins', 'Impression'], array_column($planning->thisWeek, 'label'));
        self::assertSame(['step', 'step', 'step'], array_column($planning->thisWeek, 'kind'));
        self::assertSame(['ongoing', 'ongoing', 'upcoming'], array_column($planning->thisWeek, 'state'));
        self::assertSame(['id' => $woods, 'day' => '2026-11-20'], $planning->thisWeek[1]['release'] ?? null);
        self::assertSame(['Photos', 'Annonce'], array_column($planning->later, 'label'));
        self::assertSame(['Mousse', 'Fougère', 'Sous-bois'], array_map(static fn (ReleaseView $release): string => $release->owner['name'], $planning->releases));
        self::assertSame([true, false, false], array_map(static fn (ReleaseView $release): bool => $release->past, $planning->releases));
    }

    public function testWorkStepsSkipTheWorkspaceRestDay(): void
    {
        $this->defineSettings([], 3, 1);
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-18'), null, [
            new PlannedStep('Dessins', 5),
            new PlannedStep('Impression', 4, waiting: true),
        ]));
        $this->clear();

        self::assertSame([['2026-11-08', '2026-11-13'], ['2026-11-14', '2026-11-17']], array_map(static fn (array $step): array => [$step['start'], $step['end']], $this->releases()[0]->steps));
    }

    public function testAStartedWaitingStepIsWaitingInsteadOfToDoThisWeek(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-14'), null, [
            new PlannedStep('Impression', 4, waiting: true),
            new PlannedStep('Photos', 2),
        ]));
        $this->planDesign(new PlanDesignRelease($this->design('Fougère'), new \DateTimeImmutable('2026-11-25'), null, [
            new PlannedStep('Envoi chez l\'imprimeur', 10, waiting: true),
        ]));
        $this->clear();

        $planning = $this->planning();

        self::assertSame(['Impression'], array_column($planning->waiting, 'label'));
        self::assertSame(['waiting', true, '2026-11-08', '2026-11-11', ['id' => $releaseId, 'day' => '2026-11-14']], [$planning->waiting[0]['state'], $planning->waiting[0]['waiting'] ?? null, $planning->waiting[0]['start'] ?? null, $planning->waiting[0]['end'] ?? null, $planning->waiting[0]['release'] ?? null]);
        self::assertSame(['Photos', 'Envoi chez l\'imprimeur'], array_column($planning->thisWeek, 'label'));
        self::assertSame(['upcoming', 'upcoming'], array_column($planning->thisWeek, 'state'));
    }

    public function testReleasesOfAnotherWorkspaceAreHidden(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Dessins', 5)]));

        self::actAsMemberOf('Autre atelier');

        self::assertSame([], $this->releases());
        $this->expectException(NotFound::class);
        self::getContainer()->get(TickReleaseStepHandler::class)($releaseId, 'Dessins', true);
    }

    public function testACollectionOfAnotherWorkspaceCannotBePlanned(): void
    {
        $collectionId = $this->collection('Sous-bois');

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, []));
    }

    public function testADesignOfAnotherWorkspaceCannotBePlanned(): void
    {
        $designId = $this->design('Héron');

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        $this->planDesign(new PlanDesignRelease($designId, new \DateTimeImmutable('2026-11-20'), null, []));
    }

    public function testAnEventOfAnotherWorkspaceCannotBeUsed(): void
    {
        $eventId = $this->event();

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), null, $eventId, []));
    }

    public function testAReleaseCannotBeOnADayAndAnEvent(): void
    {
        $eventId = $this->event();

        $this->expectException(DayAndEvent::class);
        $this->planDesign(new PlanDesignRelease($this->design('Héron'), new \DateTimeImmutable('2026-11-20'), $eventId, []));
    }

    public function testAReleaseOfAnotherWorkspaceCannotBeReplanned(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, []));

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($releaseId, new \DateTimeImmutable('2026-12-20'), null, []));
    }

    public function testAReleaseOfAnotherWorkspaceCannotBeCancelled(): void
    {
        $releaseId = $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, []));

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        self::getContainer()->get(CancelReleaseHandler::class)($releaseId);
    }

    public function testDeletingTheOwnerRemovesItsRelease(): void
    {
        $collectionId = $this->collection('Sous-bois');
        $designId = $this->design('Héron');
        $this->planCollection(new PlanCollectionRelease($collectionId, new \DateTimeImmutable('2026-11-20'), null, []));
        $this->planDesign(new PlanDesignRelease($designId, new \DateTimeImmutable('2026-11-25'), null, []));
        $this->clear();

        self::getContainer()->get(DeleteCollectionHandler::class)($collectionId);
        self::getContainer()->get(DeleteDesignHandler::class)($designId);
        $this->clear();

        self::assertSame([], $this->releases());
    }

    private function collection(string $name): string
    {
        return (string) self::getContainer()->get(CreateCollectionHandler::class)($name, null);
    }

    private function design(string $name, ?string $collectionId = null): string
    {
        return (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, $collectionId));
    }

    private function planCollection(PlanCollectionRelease $command): string
    {
        return (string) self::getContainer()->get(PlanCollectionReleaseHandler::class)($command);
    }

    private function planDesign(PlanDesignRelease $command): string
    {
        return (string) self::getContainer()->get(PlanDesignReleaseHandler::class)($command);
    }

    private function event(): string
    {
        return (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché de Noël', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
    }

    public function testTheStepsKeepTheirOnDiskFormat(): void
    {
        $this->defineSettings([new PlannedStep('Dessins', 5, waiting: true, done: true)], 3);
        $this->planCollection(new PlanCollectionRelease($this->collection('Sous-bois'), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Impression', 3, perDesign: true, done: true)]));

        $connection = self::getContainer()->get(Connection::class);

        self::assertSame('[{"label":"Dessins","days":5,"perDesign":false,"waiting":true}]', $connection->fetchOne('SELECT steps FROM planning_settings'));
        self::assertSame('[{"label":"Impression","days":3,"perDesign":true,"waiting":false,"done":true}]', $connection->fetchOne('SELECT steps FROM release_plan'));
    }

    /**
     * @param list<PlannedStep> $steps
     */
    private function defineSettings(array $steps, int $readyDaysBefore, ?int $restDay = null): void
    {
        self::getContainer()->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings($steps, $readyDaysBefore, $restDay));
    }

    private function planning(): PlanningView
    {
        return self::getContainer()->get(GetPlanningHandler::class)();
    }

    /**
     * @return list<ReleaseView>
     */
    private function releases(): array
    {
        return $this->planning()->releases;
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
