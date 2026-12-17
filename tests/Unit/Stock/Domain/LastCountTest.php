<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Stock\Domain\LastCount;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class LastCountTest extends TestCase
{
    public function testACountIsAfterOnlyTheIdsCreatedBeforeIt(): void
    {
        $before = new Ulid();
        $count = new Ulid();
        $after = new Ulid();
        $lastCount = new LastCount($count);

        self::assertTrue($lastCount->isAfter($before));
        self::assertFalse($lastCount->isAfter($count));
        self::assertFalse($lastCount->isAfter($after));
        self::assertFalse(new LastCount(null)->isAfter($before));
    }

    public function testTheLaterOfTwoCountsIsKept(): void
    {
        $earlier = new Ulid();
        $later = new Ulid();

        self::assertSame($later, new LastCount($earlier)->orLater($later));
        self::assertSame($later, new LastCount($later)->orLater($earlier));
        self::assertSame($earlier, new LastCount($earlier)->orLater(null));
        self::assertSame($earlier, new LastCount(null)->orLater($earlier));
        self::assertSame($earlier, new LastCount($earlier)->orLater($earlier));
    }
}
