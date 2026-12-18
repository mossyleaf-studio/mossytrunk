<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Presentation\Api;

use App\Product\Presentation\Api\BatchChannelPricePayload;
use App\Sales\Domain\PriceAdjustment;
use App\Shared\Domain\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChannelPriceParityTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, float, int}>
     */
    public static function cases(): iterable
    {
        $json = file_get_contents(__DIR__.'/../../../../Fixtures/channel-price.json');
        self::assertIsString($json);

        foreach (Json::objects(Json::decode($json), 'derived') as $index => $case) {
            yield (string) $index => [Json::int($case, 'base'), Json::string($case, 'unit'), self::number($case, 'sent'), Json::int($case, 'expected')];
        }
    }

    #[DataProvider('cases')]
    public function testDerivedPriceMatchesTheSharedFixture(int $base, string $unit, float $sent, int $expected): void
    {
        $change = (new BatchChannelPricePayload(mode: 'derived', adjustment: $sent, adjustmentUnit: $unit))->toChange();
        $adjustment = 0 !== $change->adjustmentBasisPoints
            ? PriceAdjustment::byBasisPoints($change->adjustmentBasisPoints)
            : PriceAdjustment::byCents($change->adjustmentCents);

        self::assertSame($expected, $adjustment->applyTo(Money::cents($base))->amount());
    }

    /**
     * @param array<string, mixed> $case
     */
    private static function number(array $case, string $key): float
    {
        $value = Json::at($case, $key);
        Assert::assertTrue(\is_int($value) || \is_float($value));

        return (float) $value;
    }
}
