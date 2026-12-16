<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Discount;

use App\Application\Discount\DiscountTargets;
use App\Domain\Discount\DiscountTrigger;
use App\Domain\Discount\Exception\NoDiscountCondition;
use App\Domain\Discount\Exception\NotAManualDiscount;
use App\Domain\Product\Product;
use App\Domain\Shared\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DiscountTriggerTest extends TestCase
{
    public function testNamedConstructorsGiveTheCases(): void
    {
        self::assertSame(DiscountTrigger::Automatic, DiscountTrigger::automatic());
        self::assertSame(DiscountTrigger::Manual, DiscountTrigger::manual());
        self::assertTrue(DiscountTrigger::manual()->isManual());
        self::assertFalse(DiscountTrigger::automatic()->isManual());
        self::assertTrue(DiscountTrigger::automatic()->appliesAutomatically());
        self::assertFalse(DiscountTrigger::manual()->appliesAutomatically());
    }

    public function testAManualTriggerDropsConditions(): void
    {
        $specs = [DiscountTargets::on(1, $this->sticker())];

        self::assertSame([], DiscountTrigger::manual()->conditionsFrom($specs));
        self::assertSame([], DiscountTrigger::manual()->conditionsFrom([]));
    }

    public function testAnAutomaticTriggerKeepsConditionsAndNeedsOne(): void
    {
        $specs = [DiscountTargets::on(1, $this->sticker())];

        self::assertSame($specs, DiscountTrigger::automatic()->conditionsFrom($specs));
        DomainExceptions::assertThrown(new NoDiscountCondition(), fn () => DiscountTrigger::automatic()->conditionsFrom([]));
    }

    public function testOnlyAManualTriggerCanBeGranted(): void
    {
        DiscountTrigger::manual()->assertManual('Cadeau');

        DomainExceptions::assertThrown(new NotAManualDiscount('Cadeau'), fn () => DiscountTrigger::automatic()->assertManual('Cadeau'));
    }

    private function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
    }
}
