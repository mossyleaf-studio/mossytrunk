<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\Exception\NoDiscountCondition;
use App\Discount\Domain\Exception\NotAManualDiscount;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DiscountTriggerTest extends TestCase
{
    public function testTheCasesTellHowTheyApply(): void
    {
        self::assertTrue(DiscountTrigger::Manual->isManual());
        self::assertFalse(DiscountTrigger::Automatic->isManual());
        self::assertTrue(DiscountTrigger::Automatic->appliesAutomatically());
        self::assertFalse(DiscountTrigger::Manual->appliesAutomatically());
    }

    public function testAManualTriggerDropsConditions(): void
    {
        $specs = [DiscountTargets::on(1, $this->sticker())];

        self::assertSame([], DiscountTrigger::Manual->conditionsFrom($specs));
        self::assertSame([], DiscountTrigger::Manual->conditionsFrom([]));
    }

    public function testAnAutomaticTriggerKeepsConditionsAndNeedsOne(): void
    {
        $specs = [DiscountTargets::on(1, $this->sticker())];

        self::assertSame($specs, DiscountTrigger::Automatic->conditionsFrom($specs));
        DomainExceptions::assertThrown(new NoDiscountCondition(), fn () => DiscountTrigger::Automatic->conditionsFrom([]));
    }

    public function testOnlyAManualTriggerCanBeGranted(): void
    {
        DiscountTrigger::Manual->assertManual('Cadeau');

        DomainExceptions::assertThrown(new NotAManualDiscount('Cadeau'), fn () => DiscountTrigger::Automatic->assertManual('Cadeau'));
    }

    private function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
    }
}
