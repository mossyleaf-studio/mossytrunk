<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\DiscountActionKind;
use App\Shared\Domain\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DiscountActionSavingParityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function cases(): iterable
    {
        $json = file_get_contents(__DIR__.'/../../../Fixtures/rule-price.json');
        self::assertIsString($json);

        foreach (Json::objects(Json::decode($json), 'saving') as $index => $case) {
            yield (string) $index => [Json::string($case, 'kind'), Json::int($case, 'value'), Json::int($case, 'regular'), Json::int($case, 'expected')];
        }
    }

    #[DataProvider('cases')]
    public function testSavingMatchesTheSharedFixture(string $kind, int $value, int $regular, int $expected): void
    {
        $saving = DiscountAction::of(DiscountActionKind::from($kind), $value)->saving(Money::cents($regular));

        self::assertSame($expected, max(0, $saving->amount()));
    }
}
