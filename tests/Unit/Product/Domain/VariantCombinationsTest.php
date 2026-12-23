<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\VariantCombinations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VariantCombinationsTest extends TestCase
{
    private const array FORMATS = ['15x15', '8x8'];

    /**
     * @param list<string> $held
     * @param list<string> $expected
     */
    #[DataProvider('additions')]
    public function testAddingAPartAppliesItToTheCombinations(array $held, string $part, array $expected): void
    {
        self::assertSame($expected, VariantCombinations::of($held, self::FORMATS)->adding($part)->labels());
    }

    /**
     * @return iterable<string, array{list<string>, string, list<string>}>
     */
    public static function additions(): iterable
    {
        yield 'a variant to formats' => [['15x15', '8x8'], 'vert', ['15x15 · vert', '8x8 · vert']];
        yield 'a second variant' => [['15x15 · vert', '8x8 · vert'], 'rouge', ['15x15 · vert', '15x15 · rouge', '8x8 · vert', '8x8 · rouge']];
        yield 'a format to variants' => [['vert', 'rouge'], '15X15', ['15x15 · vert', '15x15 · rouge']];
        yield 'a format to combinations, in the category order' => [['8x8 · vert'], '15x15', ['15x15 · vert', '8x8 · vert']];
        yield 'a variant to nothing' => [[], 'vert', ['vert']];
        yield 'a part already held' => [['15x15 · vert'], 'VERT', ['15x15 · vert']];
        yield 'a whole combination' => [['15x15 · vert'], '8x8 · vert', ['15x15 · vert', '8x8 · vert']];
    }

    /**
     * @param list<string> $held
     * @param list<string> $expected
     */
    #[DataProvider('optionRemovals')]
    public function testRemovingAVariantNeverTouchesAFormatSpelledLikeIt(array $held, string $option, array $expected): void
    {
        self::assertSame($expected, VariantCombinations::of($held, self::FORMATS)->removingOption($option)->labels());
    }

    /**
     * @return iterable<string, array{list<string>, string, list<string>}>
     */
    public static function optionRemovals(): iterable
    {
        yield 'a variant spelled like a format' => [['15x15 · 8x8', '8x8 · vert'], '8X8', ['8x8 · vert']];
        yield 'the last variant leaves the formats' => [['15x15 · vert', '8x8 · vert'], 'vert', ['15x15', '8x8']];
        yield 'a format alone is no variant' => [['8x8', 'vert'], '8x8', ['8x8', 'vert']];
    }

    /**
     * @param list<string> $held
     * @param list<string> $expected
     */
    #[DataProvider('removals')]
    public function testRemovingAPartRemovesEveryCombinationHoldingIt(array $held, string $part, array $expected): void
    {
        self::assertSame($expected, VariantCombinations::of($held, self::FORMATS)->removing($part)->labels());
    }

    /**
     * @return iterable<string, array{list<string>, string, list<string>}>
     */
    public static function removals(): iterable
    {
        yield 'a variant' => [['15x15 · vert', '15x15 · rouge', '8x8 · vert'], 'vert', ['15x15 · rouge']];
        yield 'the last variant leaves the formats' => [['15x15 · vert', '8x8 · vert'], 'vert', ['15x15', '8x8']];
        yield 'the last format leaves the variants' => [['15x15 · vert', '15x15 · rouge'], '15x15', ['vert', 'rouge']];
        yield 'the last bare label' => [['vert'], 'vert', []];
    }
}
