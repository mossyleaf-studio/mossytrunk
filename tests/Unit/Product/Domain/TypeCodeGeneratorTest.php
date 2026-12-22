<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\ProductTypeRepository;
use App\Product\Domain\TypeCodeGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TypeCodeGeneratorTest extends TestCase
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
        $types = self::createStub(ProductTypeRepository::class);
        $types->method('codeExists')->willReturnCallback(static fn (string $code): bool => \in_array($code, $taken, true));

        self::assertSame($expected, new TypeCodeGenerator($types)->generate('Print'));
    }
}
