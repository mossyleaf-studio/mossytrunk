<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\CategoryCode;
use App\Product\Domain\Exception\InvalidCategoryCode;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryCodeTest extends TestCase
{
    public function testACodeIsTrimmedAndUppercased(): void
    {
        self::assertSame('AFF2', CategoryCode::of(' aff2 ')->value());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function refused(): iterable
    {
        yield [''];
        yield ['   '];
        yield ['pri-1'];
        yield ['AFFICHES1'];
    }

    #[DataProvider('refused')]
    public function testACodeOfOneToEightLettersOrDigitsIsRequired(string $code): void
    {
        DomainExceptions::assertThrown(new InvalidCategoryCode(strtoupper(trim($code))), static fn () => CategoryCode::of($code));
    }

    public function testEightCharactersAreAllowed(): void
    {
        self::assertSame('ABCD1234', CategoryCode::of('abcd1234')->value());
    }
}
