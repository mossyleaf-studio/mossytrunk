<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Exception\EmptyReference;
use App\Shared\Domain\Exception\ReferenceTooLong;
use App\Shared\Domain\Reference;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class ReferenceTest extends TestCase
{
    public function testAReferenceIsTrimmed(): void
    {
        self::assertSame('CMD-1', Reference::of('  CMD-1 ')->value);
    }

    public function testABlankReferenceIsRefused(): void
    {
        DomainExceptions::assertThrown(new EmptyReference(), static fn () => Reference::of('   '));
    }

    public function testAReferenceIsKeptUpToItsMaximumLengthAndRefusedBeyond(): void
    {
        self::assertSame(64, mb_strlen(Reference::of(str_repeat('é', Reference::MAX_LENGTH))->value));
        DomainExceptions::assertThrown(new ReferenceTooLong(64), static fn () => Reference::of(str_repeat('é', Reference::MAX_LENGTH + 1)));
    }
}
