<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\InvalidTypeCode;
use App\Product\Domain\TypeCode;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TypeCodeTest extends TestCase
{
    public function testACodeIsTrimmedAndUppercased(): void
    {
        self::assertSame('AFF2', TypeCode::of(' aff2 ')->value());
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
        DomainExceptions::assertThrown(new InvalidTypeCode(strtoupper(trim($code))), static fn () => TypeCode::of($code));
    }

    public function testEightCharactersAreAllowed(): void
    {
        self::assertSame('ABCD1234', TypeCode::of('abcd1234')->value());
    }
}
