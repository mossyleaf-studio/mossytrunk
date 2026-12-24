<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\ItemKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class CoveredUnitsTest extends TestCase
{
    public function testUnitsOfVariantsDifferingByCaseAreTalliedTogether(): void
    {
        $product = new Ulid();

        $tallied = CoveredUnits::tally([
            new CoveredUnits($product, 'Rouge', 2),
            new CoveredUnits($product, 'rouge ', 1),
            new CoveredUnits($product, null, 1),
        ]);

        self::assertSame([3, 1], array_map(static fn (CoveredUnits $cover): int => $cover->quantity, $tallied));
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
