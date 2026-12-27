<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Application;

use App\Integration\Application\ExternalLine;
use App\Integration\Domain\ExternalItem;
use App\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

final class ExternalLineTest extends TestCase
{
    public function testNoTextIsLongerThanItsLimit(): void
    {
        $long = str_repeat('é', 100_000);

        $line = self::line($long, $long, $long, $long, $long, $long);

        self::assertSame([255, 255, 1000, 100], array_map(static fn (?string $text): int => mb_strlen((string) $text), [$line->externalRef, $line->name, $line->variant, $line->category]));
        self::assertNull($line->sku);
        self::assertNull($line->productId);
    }

    public function testATextAtItsLimitIsKept(): void
    {
        $texts = [str_repeat('é', 255), str_repeat('é', 255), str_repeat('é', 1000), str_repeat('é', 100), str_repeat('é', 320), str_repeat('é', 26)];

        $line = self::line(...$texts);

        self::assertSame($texts, [$line->externalRef, $line->name, $line->variant, $line->category, $line->sku, $line->productId]);
    }

    public function testSpacesAroundACutTextAreRemovedBeforeAndAfterTheCut(): void
    {
        $spaced = str_repeat(' ', 300).'Carte';

        $line = self::line('r', $spaced, $spaced, $spaced);

        self::assertSame(['Carte', 'Carte', 'Carte'], [$line->name, $line->variant, $line->category]);
        self::assertSame(str_repeat('a', 254), self::line('r', str_repeat('a', 254).' b')->name);
    }

    public function testTextsDifferingPastTheirLimitKeepDistinctItemKeys(): void
    {
        $ref = str_repeat('a', 400);
        $variant = str_repeat('b', 1200);

        self::assertSame(ExternalItem::keyOf($ref, $variant), self::line($ref, 'n', $variant)->itemKey);
        self::assertNotSame(self::line($ref.'1', 'n')->itemKey, self::line($ref.'2', 'n')->itemKey);
        self::assertNotSame(self::line('r', 'n', $variant.'1')->itemKey, self::line('r', 'n', $variant.'2')->itemKey);
    }

    public function testBytesThatAreNotUtf8AreReplaced(): void
    {
        $line = self::line("r\xff", "n\xff", "v\xff\x01", "c\xff", "s\xff", "p\xff");

        self::assertSame(['r?', 'n?', 'v?', 'c?', 's?', 'p?'], [$line->externalRef, $line->name, trim((string) $line->variant), $line->category, $line->sku, $line->productId]);
    }

    private static function line(string $ref, string $name, ?string $variant = null, ?string $category = null, ?string $sku = null, ?string $productId = null): ExternalLine
    {
        return new ExternalLine($ref, $name, Money::cents(100), 1, $variant, $category, $sku, $productId);
    }
}
