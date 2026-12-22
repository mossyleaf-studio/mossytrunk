<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\Exception\DuplicateStepLabel;
use App\Planning\Domain\Exception\EmptyStepLabel;
use App\Planning\Domain\Exception\NonPositiveStepDuration;
use App\Planning\Domain\Exception\StepDurationNotInHalfDays;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\StepList;
use PHPUnit\Framework\TestCase;

final class StepListTest extends TestCase
{
    public function testLabelsAreTrimmedAndTheOrderAndFlagsKept(): void
    {
        self::assertEquals(
            [new PlannedStep('Croquis', 0.5, perDesign: true), new PlannedStep('Impression', 2, waiting: true, done: true)],
            StepList::clean([new PlannedStep(' Croquis ', 0.5, perDesign: true), new PlannedStep('Impression', 2.0, waiting: true, done: true)]),
        );
    }

    public function testAStepNeedsALabel(): void
    {
        $this->expectException(EmptyStepLabel::class);

        StepList::clean([new PlannedStep('  ', 1)]);
    }

    public function testStepLabelsAreUnique(): void
    {
        $this->expectExceptionObject(new DuplicateStepLabel('Dessin'));

        StepList::clean([new PlannedStep('Dessin', 1), new PlannedStep(' Dessin', 2)]);
    }

    public function testAStepLastsWholeOrHalfDaysOnly(): void
    {
        $this->expectExceptionObject(new StepDurationNotInHalfDays('Dessin'));

        StepList::clean([new PlannedStep('Dessin', 1.3)]);
    }

    public function testAStepLastsAtLeastHalfADay(): void
    {
        $this->expectExceptionObject(new NonPositiveStepDuration('Dessin'));

        StepList::clean([new PlannedStep('Dessin', 0.25)]);
    }
}
