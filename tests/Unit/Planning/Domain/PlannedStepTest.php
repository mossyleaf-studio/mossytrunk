<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\PlannedStep;
use PHPUnit\Framework\TestCase;

final class PlannedStepTest extends TestCase
{
    public function testItIsBuiltFromAStoredShapeWithMissingFlags(): void
    {
        self::assertEquals(new PlannedStep('Dessin', 1.5), PlannedStep::fromStored(['label' => 'Dessin', 'days' => 1.5]));
        self::assertEquals(new PlannedStep('Dessin', 2, true, true, true), PlannedStep::fromStored(['label' => 'Dessin', 'days' => 2, 'perDesign' => true, 'waiting' => true, 'done' => true]));
    }

    public function testItIsStoredWithAllItsFlags(): void
    {
        self::assertSame(['label' => 'Dessin', 'days' => 2, 'perDesign' => true, 'waiting' => false, 'done' => true], (new PlannedStep('Dessin', 2, true, false, true))->stored());
    }

    public function testATemplateKeepsNoProgress(): void
    {
        self::assertSame(['label' => 'Dessin', 'days' => 2, 'perDesign' => true, 'waiting' => false], (new PlannedStep('Dessin', 2, true, false, true))->template());
    }

    public function testItIsTickedWithoutChangingTheOriginal(): void
    {
        $step = new PlannedStep('Dessin', 2);

        self::assertTrue($step->withDone(true)->done);
        self::assertFalse($step->done);
    }
}
