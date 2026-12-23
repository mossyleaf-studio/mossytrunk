<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\CategoryCodeGenerator;
use App\Product\Domain\CategoryRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryCodeGeneratorTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function takenCodes(): iterable
    {
        yield 'free' => [[], 'PRI'];
        yield 'taken once' => [['PRI'], 'PRI2'];
        yield 'taken twice' => [['PRI', 'PRI2'], 'PRI3'];
    }

    /**
     * @param list<string> $taken
     */
    #[DataProvider('takenCodes')]
    public function testAFreeCodeIsKeptThenNumberedFromTwo(array $taken, string $expected): void
    {
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('codeExists')->willReturnCallback(static fn (string $code): bool => \in_array($code, $taken, true));

        self::assertSame($expected, new CategoryCodeGenerator($categories)->generate('Print'));
    }
}
