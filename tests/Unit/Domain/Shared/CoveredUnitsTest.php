<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Shared;

use App\Domain\Shared\CoveredUnits;
use App\Domain\Shared\ItemKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class CoveredUnitsTest extends TestCase
{
    public function testUnitsOfVariantsDifferingByCaseAreTalliedTogether(): void
    {
        $product = new Ulid();

        $tallied = CoveredUnits::tally([
            ['productId' => $product, 'variant' => 'Rouge'],
            ['productId' => $product, 'variant' => 'rouge '],
            ['productId' => $product, 'variant' => null],
        ]);

        self::assertSame([2, 1], array_map(static fn (CoveredUnits $cover): int => $cover->quantity, $tallied));
    }

    public function testCoversTheItemOfTheSameKeyOnly(): void
    {
        $product = new Ulid();
        $cover = new CoveredUnits($product, 'Rouge', 1);

        self::assertTrue($cover->isFor(new ItemKey($product, 'ROUGE')));
        self::assertFalse($cover->isFor(new ItemKey($product, null)));
        self::assertFalse($cover->isFor(new ItemKey(new Ulid(), 'Rouge')));
    }
}
