<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\Exception\DuplicateStepLabel;
use App\Planning\Domain\Exception\EmptyStepLabel;
use App\Planning\Domain\Exception\NonPositiveStepDuration;
use App\Planning\Domain\Exception\StepDurationNotInHalfDays;
use App\Planning\Domain\Exception\UnknownRestDay;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\PlanningSettings;
use App\Shared\Domain\Exception\NegativeReadyMargin;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class PlanningSettingsTest extends TestCase
{
    public function testSettingsStartWithoutStepsAndThreeDaysOfMargin(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        self::assertSame(TestWorkspace::get(), $settings->workspace());
        self::assertEquals([], $settings->steps());
        self::assertSame(3, $settings->readyDaysBefore());
        self::assertSame(1, $settings->restDay());
    }

    public function testDefiningKeepsTheStepOrderWithTrimmedLabelsAndTheMargin(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        $settings->define([new PlannedStep(' Dessin ', 3), new PlannedStep('Impression', 2)], 5, null);

        self::assertEquals([new PlannedStep('Dessin', 3, perDesign: false, waiting: false), new PlannedStep('Impression', 2, perDesign: false, waiting: false)], $settings->steps());
        self::assertSame(5, $settings->readyDaysBefore());
    }

    public function testANegativeMarginIsRefused(): void
    {
        $this->expectException(NegativeReadyMargin::class);

        PlanningSettings::of(TestWorkspace::get())->define([], -1, null);
    }

    public function testAStepLastsHalfDaysAndCanCountPerDesign(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        $settings->define([new PlannedStep('Croquis', 0.5, perDesign: true, waiting: false), new PlannedStep('Impression', 2.0), new PlannedStep('Photos', 1.5)], 3, null);

        self::assertEquals([
            new PlannedStep('Croquis', 0.5, perDesign: true, waiting: false),
            new PlannedStep('Impression', 2, perDesign: false, waiting: false),
            new PlannedStep('Photos', 1.5, perDesign: false, waiting: false),
        ], $settings->steps());
    }

    public function testTheRestDayIsAWeekdayOrNone(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        $settings->define([], 3, 7);
        self::assertSame(7, $settings->restDay());

        $settings->define([], 3, null);
        self::assertNull($settings->restDay());
    }

    public function testAnUnknownRestDayIsRefused(): void
    {
        $this->expectException(UnknownRestDay::class);

        PlanningSettings::of(TestWorkspace::get())->define([], 3, 8);
    }

    public function testAStepCanBeAWaitingStep(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        $settings->define([new PlannedStep('Impression', 10, waiting: true)], 3, null);

        self::assertEquals([new PlannedStep('Impression', 10, perDesign: false, waiting: true)], $settings->steps());
    }

    public function testAStepLastsWholeOrHalfDaysOnly(): void
    {
        $this->expectExceptionObject(new StepDurationNotInHalfDays('Croquis'));

        PlanningSettings::of(TestWorkspace::get())->define([new PlannedStep('Croquis', 1.3)], 3, null);
    }

    public function testTheMarginCanBeZero(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());

        $settings->define([], 0, null);

        self::assertSame(0, $settings->readyDaysBefore());
    }

    public function testAStepNeedsALabel(): void
    {
        $this->expectException(EmptyStepLabel::class);

        PlanningSettings::of(TestWorkspace::get())->define([new PlannedStep('', 3)], 3, null);
    }

    public function testStepLabelsAreUnique(): void
    {
        $this->expectException(DuplicateStepLabel::class);

        PlanningSettings::of(TestWorkspace::get())->define([new PlannedStep('Dessin', 3), new PlannedStep('Dessin', 1)], 3, null);
    }

    public function testAStepLastsAtLeastHalfADay(): void
    {
        $this->expectException(NonPositiveStepDuration::class);

        PlanningSettings::of(TestWorkspace::get())->define([new PlannedStep('Dessin', 0.25)], 3, null);
    }
}
