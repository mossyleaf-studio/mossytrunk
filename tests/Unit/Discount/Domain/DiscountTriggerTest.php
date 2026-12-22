<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\Exception\NotAManualDiscount;
use App\Tests\Support\DomainExceptions;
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

    public function testOnlyAManualTriggerCanBeGranted(): void
    {
        DiscountTrigger::Manual->assertManual('Cadeau');

        DomainExceptions::assertThrown(new NotAManualDiscount('Cadeau'), fn () => DiscountTrigger::Automatic->assertManual('Cadeau'));
    }
}
