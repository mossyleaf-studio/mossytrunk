<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Commission\Application\DeleteCommission\DeleteCommissionHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Planning\Application\CommissionWork\Preview\PreviewCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Show\ShowCommissionWorkHandler;
use App\Planning\Application\CommissionWork\Tick\TickCommissionWorkHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Domain\PlannedStep;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\PlansCommissionWork;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CommissionReschedulingTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use PlansCommissionWork;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::getContainer()->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3, 1));
    }

    public function testAStepEndingWhereTheCommissionStartsMovesWithIt(): void
    {
        $this->plan('Sous-bois', '2026-11-27', null, self::steps());
        $this->save($this->input($this->commission('Portrait'), 3, '2026-11-18'));

        self::assertSame(['2026-11-15', '2026-11-22'], $this->dates()[0]);
    }

    public function testACommissionMovedOverStepsThatStayedPutMovesThemNow(): void
    {
        $this->plan('Sous-bois', '2026-11-27', null, self::steps());
        $commission = $this->commission('Portrait');
        $this->save($this->input($commission, 3, '2026-11-22'));
        $input = $this->input($commission, 3, '2026-11-18');
        $stored = $this->dates();

        self::getContainer()->get(PreviewCommissionWorkHandler::class)($input);
        self::assertSame($stored, $this->dates());

        $this->save($input);
        self::assertSame('2026-12-02', $this->planning()->releases[0]->day);
        self::assertSame(['2026-11-15', '2026-11-22'], $this->dates()[0]);
        self::assertSame(18, (int) substr(self::getContainer()->get(ShowCommissionWorkHandler::class)($commission)->plan['start'] ?? '', -2));
    }

    public function testReopeningFinishedWorkMovesOnlyTheStepsItReaches(): void
    {
        $commission = $this->commission('Portrait');
        $this->save($this->input($commission, 3, '2026-11-22'));
        self::getContainer()->get(TickCommissionWorkHandler::class)($commission, true);
        $this->clear();
        $this->plan('Sous-bois', '2026-11-27', null, self::steps());

        self::getContainer()->get(TickCommissionWorkHandler::class)($commission, false);
        $this->clear();

        self::assertSame('2026-12-02', $this->planning()->releases[0]->day);
        self::assertSame([['2026-11-15', '2026-11-18'], ['2026-11-19', '2026-11-21'], ['2026-11-27', '2026-12-01']], $this->dates());
    }

    public function testAStepTickedAroundACommissionKeepsThoseDaysOnceTheCommissionIsDeleted(): void
    {
        $releaseId = $this->plan('Sous-bois', '2026-11-27', null, [new PlannedStep('Photos', 4)]);
        $commission = $this->commission('Portrait');
        $this->save($this->input($commission, 2, '2026-11-24', 0));
        $around = $this->dates();

        self::getContainer()->get(TickReleaseStepHandler::class)($releaseId, 'Photos', true);
        $this->clear();
        self::getContainer()->get(DeleteCommissionHandler::class)($commission);
        $this->clear();

        self::assertSame($around, $this->dates());
    }

    public function testThePreviewListsEveryReleaseMovedAndEveryEventReleaseThatNoLongerFits(): void
    {
        $this->plan('Sous-bois', '2026-11-27', null, [new PlannedStep('Photos', 4)]);
        $this->plan('Rivage', '2026-11-27', null, [new PlannedStep('Photos', 4)]);
        foreach (['Forêt' => '2026-11-18', 'Dune' => '2026-11-20'] as $name => $first) {
            $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent($name, 'Lyon', new \DateTimeImmutable($first), new \DateTimeImmutable($first)));
            $this->plan($name, null, $eventId, [new PlannedStep('Dessin', 4)]);
        }

        $preview = self::getContainer()->get(PreviewCommissionWorkHandler::class)($this->input($this->commission('Portrait'), 12, '2026-11-11', 0));

        self::assertEqualsCanonicalizing(['Sous-bois', 'Rivage'], array_column($preview->moved, 'name'));
        self::assertEqualsCanonicalizing(['Forêt', 'Dune'], array_column($preview->tight, 'name'));
    }

    public function testEachCommissionKeepsItsOwnPlanAndThePlanningListsThemByStart(): void
    {
        $portrait = $this->commission('Portrait');
        $mural = $this->commission('Fresque');
        $other = $this->commission('Affiche');
        $this->save($this->input($portrait, 1, '2026-11-12', 0));
        self::mockTime('2026-11-13 10:00');
        self::getContainer()->get(TickCommissionWorkHandler::class)($portrait, true);
        $this->clear();
        $this->save($this->input($mural, 1, '2026-11-10', 0));

        self::assertSame(['Fresque', 'Portrait'], array_column($this->planning()->commissions, 'title'));
        self::assertNull(self::getContainer()->get(ShowCommissionWorkHandler::class)($other)->plan);
        self::assertSame('2026-11-10', self::getContainer()->get(ShowCommissionWorkHandler::class)($mural)->plan['start'] ?? null);
        self::assertSame('2026-11-12', self::getContainer()->get(ShowCommissionWorkHandler::class)($portrait)->plan['start'] ?? null);

        $this->save($this->input($mural, 2, '2026-11-17', 0));
        self::assertSame('2026-11-17', self::getContainer()->get(ShowCommissionWorkHandler::class)($mural)->plan['start'] ?? null);
    }

    /**
     * @return list<PlannedStep>
     */
    private static function steps(): array
    {
        return [new PlannedStep('Dessin', 3), new PlannedStep('Impression', 3, waiting: true), new PlannedStep('Photos', 4)];
    }
}
