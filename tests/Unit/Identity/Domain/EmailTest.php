<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailTooLong;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testItIsTrimmedAndLowercased(): void
    {
        self::assertSame('louis@example.com', Email::of('  Louis@Example.COM ')->value);
    }

    public function testItMustBeAnEmailAddress(): void
    {
        DomainExceptions::assertThrown(new InvalidEmail('lou'), static fn () => Email::of('lou'));
    }

    public function testItFitsTheColumn(): void
    {
        $longest = 'a@'.str_repeat(str_repeat('b', 60).'.', 2).str_repeat('c', 52).'.com';

        self::assertSame(180, mb_strlen(Email::of($longest)->value));
        DomainExceptions::assertThrown(new EmailTooLong(180), static fn () => Email::of(str_replace('@', 'a@', $longest)));
    }
}
