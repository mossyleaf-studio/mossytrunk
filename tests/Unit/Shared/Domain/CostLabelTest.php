<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\CostLabel;
use App\Shared\Domain\Exception\CostLabelTooLong;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class CostLabelTest extends TestCase
{
    public function testALabelIsTrimmed(): void
    {
        self::assertSame('Commission', CostLabel::of(' Commission ')->value);
    }

    public function testALabelIsKeptUpToItsMaximumLengthAndRefusedBeyond(): void
    {
        self::assertSame(100, mb_strlen(CostLabel::of(str_repeat('é', CostLabel::MAX_LENGTH))->value));
        DomainExceptions::assertThrown(new CostLabelTooLong(100), static fn () => CostLabel::of(str_repeat('é', CostLabel::MAX_LENGTH + 1)));
    }
}
